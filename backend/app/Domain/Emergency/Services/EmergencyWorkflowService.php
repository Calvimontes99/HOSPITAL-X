<?php

namespace App\Domain\Emergency\Services;

use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Clinical\Services\ClinicalAuditService;
use App\Domain\Clinical\Services\ClinicalStaffResolver;
use App\Domain\Emergency\Enums\EmergenciaEstado;
use App\Domain\Emergency\Models\EmergenciaEvaluacion;
use App\Domain\Emergency\Models\EmergenciaEvento;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\Emergency\Models\IngresoHospitalario;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EmergencyWorkflowService
{
    private const TRANSITIONS = [
        'registrado' => ['triaje'],
        'triaje' => ['en_evaluacion'],
        'en_evaluacion' => ['alta', 'transferido', 'admitido'],
        'admitido' => ['alta'],
    ];

    public function __construct(
        private readonly ClinicalAuditService $audit,
        private readonly ClinicalStaffResolver $staff,
    ) {}

    public function list(int $hospitalId, array $filters, User $actor): LengthAwarePaginator
    {
        $query = EmergenciaIngreso::query()
            ->forHospital($hospitalId)
            ->with(['episodio.paciente', 'identificacionTemporal', 'servicioResponsable', 'responsable'])
            ->when(isset($filters['estado']), fn ($query) => $query->where('estado', $filters['estado']))
            ->when(isset($filters['servicio_hospitalario_id']), fn ($query) => $query
                ->where('servicio_hospitalario_id', $filters['servicio_hospitalario_id']))
            ->orderByDesc('llegada_en');

        $results = $query->paginate(min((int) ($filters['per_page'] ?? 25), 100));
        foreach ($results->items() as $emergency) {
            $this->audit->recordPatientAccess(
                $hospitalId,
                $emergency->episodio,
                $actor,
                EmergenciaIngreso::class,
                (int) $emergency->getKey(),
                'lectura',
            );
        }

        return $results;
    }

    public function find(int $hospitalId, int $emergencyId, User $actor): EmergenciaIngreso
    {
        $emergency = EmergenciaIngreso::query()
            ->forHospital($hospitalId)
            ->with([
                'episodio.paciente.documentos',
                'identificacionTemporal',
                'servicioResponsable',
                'responsable',
                'evaluaciones.medico.personal',
                'eventos.servicioOrigen',
                'eventos.servicioDestino',
                'eventos.responsableAnterior',
                'eventos.responsableNuevo',
            ])
            ->whereKey($emergencyId)
            ->firstOrFail();

        $this->audit->recordPatientAccess(
            $hospitalId,
            $emergency->episodio,
            $actor,
            EmergenciaIngreso::class,
            $emergencyId,
            'lectura',
        );

        return $emergency;
    }

    public function history(int $hospitalId, int $emergencyId, User $actor)
    {
        $emergency = EmergenciaIngreso::query()
            ->forHospital($hospitalId)
            ->with(['episodio.paciente', 'eventos.servicioOrigen', 'eventos.servicioDestino', 'eventos.realizadoPor'])
            ->whereKey($emergencyId)
            ->firstOrFail();

        $this->audit->recordPatientAccess(
            $hospitalId,
            $emergency->episodio,
            $actor,
            EmergenciaEvento::class,
            $emergencyId,
            'lectura',
        );

        return $emergency->eventos;
    }

    public function evaluations(int $hospitalId, int $emergencyId, User $actor)
    {
        $emergency = EmergenciaIngreso::query()
            ->forHospital($hospitalId)
            ->with('episodio.paciente')
            ->whereKey($emergencyId)
            ->firstOrFail();
        $evaluations = $emergency->evaluaciones()
            ->with(['medico.personal', 'consulta'])
            ->orderByDesc('evaluado_en')
            ->get();

        $this->recordAccess($hospitalId, $emergency, $actor, 'lectura');

        return $evaluations;
    }

    public function transition(int $hospitalId, int $emergencyId, string $nextState, string $reason, User $actor): EmergenciaIngreso
    {
        return DB::transaction(function () use ($hospitalId, $emergencyId, $nextState, $reason, $actor): EmergenciaIngreso {
            $emergency = $this->lockEmergency($hospitalId, $emergencyId);
            $previous = $emergency->estado->value;
            if (! in_array($nextState, self::TRANSITIONS[$previous] ?? [], true)) {
                throw new ClinicalWorkflowException(
                    'emergency_state_transition_invalid',
                    'La transición de estado de emergencia solicitada no está permitida.',
                );
            }

            if ($nextState === EmergenciaEstado::Triaje->value
                && ! $emergency->episodio->triajes()->exists()) {
                throw new ClinicalWorkflowException(
                    'emergency_triage_required',
                    'Debe existir una evaluación de triaje antes de pasar a este estado.',
                );
            }

            if ($nextState === EmergenciaEstado::EnEvaluacion->value
                && ! $emergency->evaluaciones()->exists()) {
                throw new ClinicalWorkflowException(
                    'emergency_evaluation_required',
                    'Debe registrarse una evaluación médica antes de iniciar la evaluación de emergencia.',
                );
            }

            if ($nextState === EmergenciaEstado::Admitido->value
                && ! IngresoHospitalario::query()->forHospital($hospitalId)
                    ->where('episodio_clinico_id', $emergency->episodio_clinico_id)
                    ->where('estado', 'aceptado')
                    ->whereHas('hospitalizacion', fn ($query) => $query->where('estado', 'admitida'))
                    ->exists()) {
                throw new ClinicalWorkflowException(
                    'emergency_inpatient_admission_required',
                    'El ingreso de emergencia requiere una solicitud de internación aceptada.',
                );
            }

            if ($previous === EmergenciaEstado::Admitido->value
                && $nextState === EmergenciaEstado::Alta->value
                && ! $emergency->episodio->hospitalizaciones()
                    ->where('estado', 'alta')
                    ->whereHas('alta')
                    ->exists()) {
                throw new ClinicalWorkflowException(
                    'emergency_inpatient_discharge_required',
                    'El estado de alta requiere el alta hospitalaria registrada.',
                );
            }

            $emergency->forceFill(['estado' => $nextState])->save();
            $this->recordEvent($emergency, $actor, 'estado_cambiado', [
                'estado_anterior' => $previous,
                'estado_nuevo' => $nextState,
                'motivo' => $reason,
            ]);
            $this->audit->recordOperation($hospitalId, $actor, 'emergency_state_changed', $emergency, [
                'estado' => $previous,
            ], [
                'estado' => $nextState,
                'motivo' => $reason,
            ]);
            $this->recordAccess($hospitalId, $emergency, $actor, 'actualizacion');

            return $this->loadEmergency($emergency);
        });
    }

    public function triageStarted(EpisodioClinico $episode, User $actor): void
    {
        $emergency = EmergenciaIngreso::query()
            ->forHospital((int) $episode->hospital_id)
            ->where('episodio_clinico_id', $episode->getKey())
            ->lockForUpdate()
            ->first();

        if ($emergency === null || $emergency->estado !== EmergenciaEstado::Registrado) {
            return;
        }

        $emergency->forceFill(['estado' => EmergenciaEstado::Triaje])->save();
        $this->recordEvent($emergency, $actor, 'estado_cambiado', [
            'estado_anterior' => EmergenciaEstado::Registrado->value,
            'estado_nuevo' => EmergenciaEstado::Triaje->value,
            'motivo' => 'Triaje registrado.',
        ]);
        $this->audit->recordOperation(
            (int) $episode->hospital_id,
            $actor,
            'emergency_state_changed',
            $emergency,
            ['estado' => EmergenciaEstado::Registrado->value],
            ['estado' => EmergenciaEstado::Triaje->value],
        );
    }

    public function assign(
        int $hospitalId,
        int $emergencyId,
        ?int $serviceId,
        ?int $personnelId,
        User $actor,
    ): EmergenciaIngreso {
        return DB::transaction(function () use ($hospitalId, $emergencyId, $serviceId, $personnelId, $actor): EmergenciaIngreso {
            $emergency = $this->lockEmergency($hospitalId, $emergencyId);
            $newServiceId = $serviceId ?? $emergency->servicio_hospitalario_id;
            $newPersonnelId = $personnelId ?? $emergency->responsable_personal_hospitalario_id;

            if ($serviceId !== null) {
                ServicioHospitalario::query()
                    ->forHospital($hospitalId)
                    ->whereKey($serviceId)
                    ->where('estado', 'activo')
                    ->firstOrFail();
            }
            if ($personnelId !== null) {
                $this->staff->activePersonnel($hospitalId, $personnelId);
            }
            if ($newServiceId === $emergency->servicio_hospitalario_id
                && $newPersonnelId === $emergency->responsable_personal_hospitalario_id) {
                throw new ClinicalWorkflowException(
                    'emergency_assignment_unchanged',
                    'La asignación ya tiene esos valores.',
                );
            }

            $before = [
                'servicio_hospitalario_id' => $emergency->servicio_hospitalario_id,
                'responsable_personal_hospitalario_id' => $emergency->responsable_personal_hospitalario_id,
            ];
            $emergency->forceFill([
                'servicio_hospitalario_id' => $newServiceId,
                'responsable_personal_hospitalario_id' => $newPersonnelId,
            ])->save();
            $this->recordEvent($emergency, $actor, 'asignacion_actualizada', [
                'servicio_origen_id' => $before['servicio_hospitalario_id'],
                'servicio_destino_id' => $newServiceId,
                'responsable_anterior_id' => $before['responsable_personal_hospitalario_id'],
                'responsable_nuevo_id' => $newPersonnelId,
            ]);
            $this->audit->recordOperation($hospitalId, $actor, 'emergency_assignment_updated', $emergency, $before, [
                'servicio_hospitalario_id' => $newServiceId,
                'responsable_personal_hospitalario_id' => $newPersonnelId,
            ]);
            $this->recordAccess($hospitalId, $emergency, $actor, 'actualizacion');

            return $this->loadEmergency($emergency);
        });
    }

    public function transfer(
        int $hospitalId,
        int $emergencyId,
        int $destinationServiceId,
        string $reason,
        User $actor,
    ): EmergenciaIngreso {
        return DB::transaction(function () use ($hospitalId, $emergencyId, $destinationServiceId, $reason, $actor): EmergenciaIngreso {
            $emergency = $this->lockEmergency($hospitalId, $emergencyId);
            if (in_array($emergency->estado->value, [EmergenciaEstado::Alta->value, EmergenciaEstado::Transferido->value], true)) {
                throw new ClinicalWorkflowException(
                    'emergency_terminal_state',
                    'No se puede trasladar un ingreso que ya está cerrado.',
                );
            }

            $destination = ServicioHospitalario::query()
                ->forHospital($hospitalId)
                ->whereKey($destinationServiceId)
                ->where('estado', 'activo')
                ->firstOrFail();
            $originId = $emergency->servicio_hospitalario_id;
            if ((int) $originId === (int) $destination->getKey()) {
                throw new ClinicalWorkflowException(
                    'emergency_transfer_destination_unchanged',
                    'El servicio de destino debe ser distinto al servicio actual.',
                );
            }

            $emergency->forceFill(['servicio_hospitalario_id' => $destination->getKey()])->save();
            $this->recordEvent($emergency, $actor, 'traslado', [
                'servicio_origen_id' => $originId,
                'servicio_destino_id' => $destination->getKey(),
                'motivo' => $reason,
            ]);
            $this->audit->recordOperation($hospitalId, $actor, 'emergency_transferred', $emergency, [
                'servicio_hospitalario_id' => $originId,
            ], [
                'servicio_hospitalario_id' => $destination->getKey(),
                'motivo' => $reason,
            ]);
            $this->recordAccess($hospitalId, $emergency, $actor, 'actualizacion');

            return $this->loadEmergency($emergency);
        });
    }

    public function evaluate(int $hospitalId, int $emergencyId, array $data, User $actor): EmergenciaEvaluacion
    {
        return DB::transaction(function () use ($hospitalId, $emergencyId, $data, $actor): EmergenciaEvaluacion {
            $emergency = $this->lockEmergency($hospitalId, $emergencyId);
            if (! in_array($emergency->estado->value, [EmergenciaEstado::Triaje->value, EmergenciaEstado::EnEvaluacion->value], true)) {
                throw new ClinicalWorkflowException(
                    'emergency_evaluation_state_conflict',
                    'Solo se pueden registrar evaluaciones en los estados de triaje o evaluación.',
                );
            }

            $doctor = $this->staff->doctor($hospitalId, $actor);
            $consultationId = $data['consulta_medica_id'] ?? null;
            if ($consultationId !== null) {
                ConsultaMedica::query()
                    ->forHospital($hospitalId)
                    ->whereKey($consultationId)
                    ->where('episodio_clinico_id', $emergency->episodio_clinico_id)
                    ->firstOrFail();
            }

            $evaluation = new EmergenciaEvaluacion;
            $evaluation->forceFill([
                'hospital_id' => $hospitalId,
                'emergencia_ingreso_id' => $emergency->getKey(),
                'episodio_clinico_id' => $emergency->episodio_clinico_id,
                'consulta_medica_id' => $consultationId,
                'evaluado_por_medico_id' => $doctor->getKey(),
                'tipo' => $data['tipo'],
                'prioridad' => $data['prioridad'],
                'hallazgos' => $data['hallazgos'] ?? null,
                'evaluado_en' => $data['evaluado_en'] ?? now(),
            ])->save();

            if ($emergency->estado === EmergenciaEstado::Triaje) {
                $emergency->forceFill(['estado' => EmergenciaEstado::EnEvaluacion])->save();
                $this->recordEvent($emergency, $actor, 'estado_cambiado', [
                    'estado_anterior' => EmergenciaEstado::Triaje->value,
                    'estado_nuevo' => EmergenciaEstado::EnEvaluacion->value,
                    'motivo' => 'Evaluación médica registrada.',
                ]);
            }

            $this->recordEvent($emergency, $actor, 'evaluacion_registrada', [
                'detalles' => [
                    'evaluacion_id' => $evaluation->getKey(),
                    'tipo' => $evaluation->tipo,
                    'prioridad' => $evaluation->prioridad->value,
                ],
            ]);
            $this->audit->recordOperation($hospitalId, $actor, 'emergency_evaluation_registered', $evaluation, null, [
                'emergencia_ingreso_id' => $emergency->getKey(),
                'tipo' => $evaluation->tipo,
                'prioridad' => $evaluation->prioridad->value,
            ]);
            $this->recordAccess($hospitalId, $emergency, $actor, 'creacion');

            return $evaluation->load(['medico.personal', 'consulta']);
        });
    }

    private function lockEmergency(int $hospitalId, int $emergencyId): EmergenciaIngreso
    {
        return EmergenciaIngreso::query()
            ->forHospital($hospitalId)
            ->whereKey($emergencyId)
            ->lockForUpdate()
            ->with(['episodio.triajes', 'servicioResponsable', 'responsable'])
            ->firstOrFail();
    }

    private function loadEmergency(EmergenciaIngreso $emergency): EmergenciaIngreso
    {
        return $emergency->refresh()->load([
            'episodio.paciente.documentos',
            'identificacionTemporal',
            'servicioResponsable',
            'responsable',
            'eventos.servicioOrigen',
            'eventos.servicioDestino',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordEvent(EmergenciaIngreso $emergency, User $actor, string $type, array $data): EmergenciaEvento
    {
        $event = new EmergenciaEvento;
        $event->forceFill($data + [
            'hospital_id' => $emergency->hospital_id,
            'emergencia_ingreso_id' => $emergency->getKey(),
            'tipo' => $type,
            'realizado_por_user_id' => $actor->getKey(),
            'ocurrido_en' => now(),
        ])->save();

        return $event;
    }

    private function recordAccess(int $hospitalId, EmergenciaIngreso $emergency, User $actor, string $action): void
    {
        $this->audit->recordPatientAccess(
            $hospitalId,
            $emergency->episodio,
            $actor,
            EmergenciaIngreso::class,
            (int) $emergency->getKey(),
            $action,
        );
    }
}
