<?php

namespace App\Domain\Emergency\Services;

use App\Domain\Administration\Models\Cama;
use App\Domain\Administration\Models\Departamento;
use App\Domain\Administration\Models\Habitacion;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Enums\EpisodioEstado;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Services\ClinicalAuditService;
use App\Domain\Clinical\Services\ClinicalStaffResolver;
use App\Domain\Emergency\Enums\EmergenciaEstado;
use App\Domain\Emergency\Models\AltaHospitalaria;
use App\Domain\Emergency\Models\AsignacionCama;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\Emergency\Models\Hospitalizacion;
use App\Domain\Emergency\Models\IngresoHospitalario;
use App\Domain\Emergency\Models\TrasladoHospitalario;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InpatientWorkflowService
{
    public function __construct(
        private readonly ClinicalAuditService $audit,
        private readonly ClinicalStaffResolver $staff,
        private readonly EmergencyWorkflowService $emergencies,
    ) {}

    public function admissionRequests(int $hospitalId, array $filters, User $actor): LengthAwarePaginator
    {
        $results = IngresoHospitalario::query()
            ->forHospital($hospitalId)
            ->with(['episodio.paciente', 'medicoSolicitante.personal', 'servicioSolicitado', 'solicitadoPor', 'decididoPor', 'hospitalizacion'])
            ->when(isset($filters['estado']), fn ($query) => $query->where('estado', $filters['estado']))
            ->when(isset($filters['episodio_clinico_id']), fn ($query) => $query->where('episodio_clinico_id', $filters['episodio_clinico_id']))
            ->orderByDesc('solicitado_en')
            ->paginate(min((int) ($filters['per_page'] ?? 25), 100));
        foreach ($results->items() as $request) {
            $this->audit->recordPatientAccess($hospitalId, $request->episodio, $actor, IngresoHospitalario::class, (int) $request->getKey(), 'lectura');
        }

        return $results;
    }

    public function admissionRequest(int $hospitalId, int $requestId, User $actor): IngresoHospitalario
    {
        $request = IngresoHospitalario::query()->forHospital($hospitalId)
            ->with(['episodio.paciente', 'medicoSolicitante.personal', 'servicioSolicitado', 'solicitadoPor', 'decididoPor', 'hospitalizacion.servicio'])
            ->whereKey($requestId)->firstOrFail();
        $this->audit->recordPatientAccess($hospitalId, $request->episodio, $actor, IngresoHospitalario::class, $requestId, 'lectura');

        return $request;
    }

    public function requestAdmission(int $hospitalId, int $episodeId, array $data, User $actor): IngresoHospitalario
    {
        return DB::transaction(function () use ($hospitalId, $episodeId, $data, $actor): IngresoHospitalario {
            $episode = EpisodioClinico::query()->forHospital($hospitalId)->lockForUpdate()->findOrFail($episodeId);
            if ($episode->estado !== EpisodioEstado::Abierto) {
                throw new ClinicalWorkflowException('inpatient_episode_not_open', 'Solo se admiten episodios clínicos abiertos.');
            }

            $doctor = $this->staff->doctor($hospitalId, $actor);
            $service = ServicioHospitalario::query()
                ->forHospital($hospitalId)
                ->whereKey($data['servicio_solicitado_id'])
                ->firstOrFail();
            if (IngresoHospitalario::query()->forHospital($hospitalId)
                ->where('episodio_clinico_id', $episodeId)->where('estado', 'solicitado')->exists()) {
                throw new ClinicalWorkflowException('inpatient_request_already_pending', 'El episodio ya tiene una solicitud de internación pendiente.');
            }
            if (Hospitalizacion::query()->forHospital($hospitalId)
                ->where('episodio_clinico_id', $episodeId)->where('estado', 'admitida')->exists()) {
                throw new ClinicalWorkflowException('inpatient_stay_already_active', 'El episodio ya tiene una internación activa.');
            }

            if (isset($data['evaluacion_emergencia_id'])) {
                $evaluationMatchesEpisode = DB::table('emergencias_evaluaciones')
                    ->where('id', $data['evaluacion_emergencia_id'])
                    ->where('hospital_id', $hospitalId)
                    ->where('episodio_clinico_id', $episodeId)
                    ->exists();
                if (! $evaluationMatchesEpisode) {
                    throw new ClinicalWorkflowException(
                        'emergency_evaluation_episode_mismatch',
                        'La evaluación de emergencia no pertenece al episodio indicado.',
                    );
                }
            }

            $request = new IngresoHospitalario;
            $request->forceFill([
                'hospital_id' => $hospitalId,
                'episodio_clinico_id' => $episode->getKey(),
                'evaluacion_emergencia_id' => $data['evaluacion_emergencia_id'] ?? null,
                'solicitado_por_user_id' => $actor->getKey(),
                'solicitado_por_medico_id' => $doctor->getKey(),
                'servicio_solicitado_id' => $service->getKey(),
                'estado' => 'solicitado',
                'motivo' => $data['motivo'],
                'indicacion' => $data['indicacion'],
                'solicitado_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_admission_requested', $request, null, [
                'episodio_clinico_id' => $episode->getKey(),
                'servicio_solicitado_id' => $service->getKey(),
                'estado' => 'solicitado',
            ]);
            $this->audit->recordPatientAccess($hospitalId, $episode, $actor, 'ingreso_hospitalario', $request->getKey(), 'creacion');

            return $request->load(['episodio.paciente', 'medicoSolicitante.personal', 'servicioSolicitado']);
        });
    }

    public function decideAdmission(int $hospitalId, int $requestId, string $decision, ?string $reason, User $actor): IngresoHospitalario
    {
        return DB::transaction(function () use ($hospitalId, $requestId, $decision, $reason, $actor): IngresoHospitalario {
            $request = IngresoHospitalario::query()->forHospital($hospitalId)
                ->whereKey($requestId)->lockForUpdate()->with('episodio')->firstOrFail();
            if ($request->estado->value !== 'solicitado') {
                throw new ClinicalWorkflowException('inpatient_request_already_decided', 'La solicitud ya fue decidida.');
            }
            if (! in_array($decision, ['aceptado', 'rechazado'], true)) {
                throw new ClinicalWorkflowException('inpatient_decision_invalid', 'La decisión de internación no es válida.');
            }

            $before = ['estado' => $request->estado->value];
            $request->forceFill([
                'estado' => $decision,
                'decidido_por_user_id' => $actor->getKey(),
                'decidido_en' => now(),
                'motivo_decision' => $reason,
            ])->save();
            $stay = null;
            if ($decision === 'aceptado') {
                $stay = new Hospitalizacion;
                $stay->forceFill([
                    'hospital_id' => $hospitalId,
                    'ingreso_hospitalario_id' => $request->getKey(),
                    'episodio_clinico_id' => $request->episodio_clinico_id,
                    'servicio_hospitalario_id' => $request->servicio_solicitado_id,
                    'admitido_por_user_id' => $actor->getKey(),
                    'estado' => 'admitida',
                    'admitido_en' => now(),
                ])->save();
            }

            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_admission_decided', $request, $before, [
                'estado' => $decision,
                'hospitalizacion_id' => $stay?->getKey(),
            ]);
            $this->audit->recordPatientAccess($hospitalId, $request->episodio, $actor, 'ingreso_hospitalario', $request->getKey(), 'actualizacion');

            if ($decision === 'aceptado') {
                $emergency = EmergenciaIngreso::query()->forHospital($hospitalId)
                    ->where('episodio_clinico_id', $request->episodio_clinico_id)->first();
                if ($emergency !== null) {
                    $this->emergencies->transition(
                        $hospitalId,
                        (int) $emergency->getKey(),
                        EmergenciaEstado::Admitido->value,
                        'Ingreso hospitalario autorizado.',
                        $actor,
                    );
                }
            }

            return $request->fresh()->load([
                'episodio.paciente',
                'medicoSolicitante.personal',
                'servicioSolicitado',
                'decididoPor',
                'hospitalizacion.servicio',
            ]);
        });
    }

    public function cancelAdmissionRequest(int $hospitalId, int $requestId, string $reason, User $actor): IngresoHospitalario
    {
        return DB::transaction(function () use ($hospitalId, $requestId, $reason, $actor): IngresoHospitalario {
            $request = IngresoHospitalario::query()->forHospital($hospitalId)
                ->whereKey($requestId)->lockForUpdate()->with('episodio')->firstOrFail();
            if ($request->estado->value !== 'solicitado') {
                throw new ClinicalWorkflowException('inpatient_request_already_decided', 'Solo se cancelan solicitudes pendientes.');
            }

            $request->forceFill([
                'estado' => 'cancelado',
                'decidido_por_user_id' => $actor->getKey(),
                'decidido_en' => now(),
                'motivo_decision' => $reason,
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_admission_cancelled', $request, [
                'estado' => 'solicitado',
            ], ['estado' => 'cancelado']);
            $this->audit->recordPatientAccess($hospitalId, $request->episodio, $actor, 'ingreso_hospitalario', $request->getKey(), 'actualizacion');

            return $request->fresh()->load(['episodio.paciente', 'servicioSolicitado']);
        });
    }

    public function hospitalizations(int $hospitalId, array $filters, User $actor): LengthAwarePaginator
    {
        $results = Hospitalizacion::query()->forHospital($hospitalId)
            ->with([
                'episodio.paciente',
                'ingreso.servicioSolicitado',
                'servicio',
                'asignacionActiva.cama.habitacion',
                'alta',
            ])
            ->when(isset($filters['estado']), fn ($query) => $query->where('estado', $filters['estado']))
            ->when(isset($filters['servicio_hospitalario_id']), fn ($query) => $query->where('servicio_hospitalario_id', $filters['servicio_hospitalario_id']))
            ->when(isset($filters['paciente_id']), fn ($query) => $query->whereHas('episodio', fn ($episode) => $episode->where('paciente_id', $filters['paciente_id'])))
            ->orderByDesc('admitido_en')
            ->paginate(min((int) ($filters['per_page'] ?? 25), 100));
        foreach ($results->items() as $stay) {
            $this->audit->recordPatientAccess($hospitalId, $stay->episodio, $actor, Hospitalizacion::class, (int) $stay->getKey(), 'lectura');
        }

        return $results;
    }

    public function hospitalization(
        int $hospitalId,
        int $stayId,
        User $actor,
        bool $includeClinicalHistory = false,
    ): Hospitalizacion {
        $relations = [
            'episodio.paciente',
            'ingreso.medicoSolicitante.personal',
            'ingreso.servicioSolicitado',
            'servicio',
            'admitidoPor',
            'asignacionesCama.cama.habitacion.departamento',
            'asignacionesCama.cama.habitacion.servicio',
            'asignacionesCama.asignadaPor',
            'asignacionesCama.liberadaPor',
            'traslados.asignacionOrigen.cama.habitacion',
            'traslados.camaDestino.habitacion',
            'traslados.solicitadoPor',
            'traslados.aceptadoPor',
            'alta.responsableMedico.personal',
            'alta.registradoPor',
        ];
        if ($includeClinicalHistory) {
            $relations[] = 'episodio.consultas.evoluciones';
            $relations[] = 'episodio.registrosEnfermeria';
        }

        $stay = Hospitalizacion::query()->forHospital($hospitalId)
            ->with($relations)
            ->whereKey($stayId)
            ->firstOrFail();
        $this->audit->recordPatientAccess($hospitalId, $stay->episodio, $actor, Hospitalizacion::class, $stayId, 'lectura');

        return $stay;
    }

    public function rooms(int $hospitalId): Collection
    {
        return Habitacion::query()->forHospital($hospitalId)
            ->with(['departamento', 'servicio'])
            ->orderBy('edificio')->orderBy('piso')->orderBy('codigo')->get();
    }

    public function beds(int $hospitalId, array $filters = [], bool $availableOnly = false): Collection
    {
        $query = Cama::query()->forHospital($hospitalId)
            ->with(['habitacion.departamento', 'habitacion.servicio'])
            ->withCount(['asignacionesActivas as asignaciones_activas_count'])
            ->when(isset($filters['servicio_hospitalario_id']), fn ($query) => $query->whereHas(
                'habitacion', fn ($room) => $room->where('servicio_hospitalario_id', $filters['servicio_hospitalario_id']),
            ))
            ->when(isset($filters['departamento_id']), fn ($query) => $query->whereHas(
                'habitacion', fn ($room) => $room->where('departamento_id', $filters['departamento_id']),
            ))
            ->when(isset($filters['edificio']), fn ($query) => $query->whereHas(
                'habitacion', fn ($room) => $room->where('edificio', $filters['edificio']),
            ))
            ->when(isset($filters['piso']), fn ($query) => $query->whereHas(
                'habitacion', fn ($room) => $room->where('piso', $filters['piso']),
            ))
            ->when($availableOnly, fn ($query) => $query
                ->where('estado', 'disponible')
                ->whereDoesntHave('asignacionesActivas')
                ->whereHas('habitacion', fn ($room) => $room->where('estado', 'activa')));

        return $query->orderBy('habitacion_id')->orderBy('codigo')->get();
    }

    public function createRoom(int $hospitalId, array $data, User $actor): Habitacion
    {
        return DB::transaction(function () use ($hospitalId, $data, $actor): Habitacion {
            $department = Departamento::query()->forHospital($hospitalId)->whereKey($data['departamento_id'])->firstOrFail();
            if (isset($data['servicio_hospitalario_id'])) {
                $service = ServicioHospitalario::query()->forHospital($hospitalId)
                    ->whereKey($data['servicio_hospitalario_id'])->firstOrFail();
                if ($service->departamento_id !== null && (int) $service->departamento_id !== (int) $department->getKey()) {
                    throw new ClinicalWorkflowException('room_service_department_mismatch', 'El servicio no pertenece a la unidad seleccionada.');
                }
            }

            $room = new Habitacion;
            $room->forceFill([
                'hospital_id' => $hospitalId,
                'departamento_id' => $department->getKey(),
                'servicio_hospitalario_id' => $data['servicio_hospitalario_id'] ?? null,
                'edificio' => $data['edificio'] ?? null,
                'piso' => $data['piso'] ?? null,
                'codigo' => $data['codigo'],
                'nombre' => $data['nombre'] ?? null,
                'tipo' => $data['tipo'] ?? 'general',
                'estado' => 'activa',
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_room_created', $room, null, [
                'departamento_id' => $room->departamento_id,
                'servicio_hospitalario_id' => $room->servicio_hospitalario_id,
            ]);

            return $room->load(['departamento', 'servicio']);
        });
    }

    public function createBed(int $hospitalId, int $roomId, string $code, User $actor): Cama
    {
        return DB::transaction(function () use ($hospitalId, $roomId, $code, $actor): Cama {
            $room = Habitacion::query()->forHospital($hospitalId)->whereKey($roomId)->lockForUpdate()->firstOrFail();
            if ($room->estado !== 'activa') {
                throw new ClinicalWorkflowException('room_not_active', 'Solo se agregan camas a habitaciones activas.');
            }

            $bed = new Cama;
            $bed->forceFill([
                'hospital_id' => $hospitalId,
                'habitacion_id' => $room->getKey(),
                'codigo' => $code,
                'estado' => 'disponible',
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_bed_created', $bed, null, [
                'habitacion_id' => $room->getKey(),
            ]);

            return $bed->load('habitacion.departamento', 'habitacion.servicio')
                ->loadCount(['asignacionesActivas as asignaciones_activas_count']);
        });
    }

    public function updateBedStatus(int $hospitalId, int $bedId, string $status, User $actor): Cama
    {
        return DB::transaction(function () use ($hospitalId, $bedId, $status, $actor): Cama {
            $bed = Cama::query()->forHospital($hospitalId)->whereKey($bedId)
                ->lockForUpdate()->firstOrFail();
            if (! in_array($status, ['disponible', 'bloqueada', 'mantenimiento'], true)) {
                throw new ClinicalWorkflowException('bed_status_invalid', 'El estado operativo de cama solicitado no es válido.');
            }
            if ($bed->asignacionesActivas()->exists()) {
                throw new ClinicalWorkflowException('bed_occupied', 'No se puede cambiar el estado de una cama ocupada.');
            }
            if (TrasladoHospitalario::query()->forHospital($hospitalId)
                ->where('cama_destino_id', $bedId)->whereIn('estado', ['solicitado', 'aceptado'])->exists()) {
                throw new ClinicalWorkflowException('bed_reserved_for_transfer', 'La cama está reservada para un traslado pendiente.');
            }

            $before = ['estado' => $bed->estado];
            $bed->forceFill(['estado' => $status])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_bed_status_changed', $bed, $before, [
                'estado' => $status,
            ]);

            return $bed->load('habitacion.departamento', 'habitacion.servicio')
                ->loadCount(['asignacionesActivas as asignaciones_activas_count']);
        });
    }

    public function assignBed(int $hospitalId, int $stayId, int $bedId, User $actor): AsignacionCama
    {
        return DB::transaction(function () use ($hospitalId, $stayId, $bedId, $actor): AsignacionCama {
            $stay = Hospitalizacion::query()->forHospital($hospitalId)->whereKey($stayId)
                ->lockForUpdate()->with('episodio')->firstOrFail();
            if ($stay->estado->value !== 'admitida') {
                throw new ClinicalWorkflowException('inpatient_stay_not_active', 'Solo se asignan camas a internaciones activas.');
            }
            if (AsignacionCama::query()->forHospital($hospitalId)
                ->where('hospitalizacion_id', $stayId)->whereNull('liberada_en')->exists()) {
                throw new ClinicalWorkflowException('inpatient_bed_already_assigned', 'La internación ya tiene una cama activa.');
            }

            $bed = Cama::query()->forHospital($hospitalId)
                ->whereKey($bedId)->lockForUpdate()->with('habitacion')->firstOrFail();
            $this->assertBedAvailable($hospitalId, $bed, $stay);

            $assignment = new AsignacionCama;
            $assignment->forceFill([
                'hospital_id' => $hospitalId,
                'hospitalizacion_id' => $stayId,
                'cama_id' => $bedId,
                'asignada_por_user_id' => $actor->getKey(),
                'asignada_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_bed_assigned', $assignment, null, [
                'hospitalizacion_id' => $stayId,
                'cama_id' => $bedId,
            ]);
            $this->audit->recordPatientAccess($hospitalId, $stay->episodio, $actor, AsignacionCama::class, $assignment->getKey(), 'creacion');

            return $assignment->load('cama.habitacion.departamento', 'asignadaPor');
        });
    }

    public function releaseBed(int $hospitalId, int $assignmentId, string $reason, User $actor): AsignacionCama
    {
        return DB::transaction(function () use ($hospitalId, $assignmentId, $reason, $actor): AsignacionCama {
            $assignment = AsignacionCama::query()->forHospital($hospitalId)
                ->whereKey($assignmentId)->lockForUpdate()->with(['hospitalizacion.episodio', 'cama'])->firstOrFail();
            if ($assignment->liberada_en !== null) {
                throw new ClinicalWorkflowException('bed_assignment_already_released', 'La asignación ya fue liberada.');
            }
            if ($assignment->hospitalizacion->estado->value === 'admitida') {
                throw new ClinicalWorkflowException(
                    'active_inpatient_bed_requires_transfer_or_discharge',
                    'Una cama de internación activa solo se libera mediante un traslado o el alta.',
                );
            }

            $this->releaseAssignment($assignment, $actor, $reason);
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_bed_released', $assignment, [
                'cama_id' => $assignment->cama_id,
            ], ['motivo' => $reason]);
            $this->audit->recordPatientAccess($hospitalId, $assignment->hospitalizacion->episodio, $actor, AsignacionCama::class, $assignment->getKey(), 'actualizacion');

            return $assignment->fresh()->load('cama.habitacion');
        });
    }

    public function createTransfer(int $hospitalId, int $stayId, int $destinationBedId, string $reason, User $actor): TrasladoHospitalario
    {
        return DB::transaction(function () use ($hospitalId, $stayId, $destinationBedId, $reason, $actor): TrasladoHospitalario {
            $stay = Hospitalizacion::query()->forHospital($hospitalId)->whereKey($stayId)
                ->lockForUpdate()->with('episodio')->firstOrFail();
            if ($stay->estado->value !== 'admitida') {
                throw new ClinicalWorkflowException('inpatient_stay_not_active', 'Solo se trasladan internaciones activas.');
            }
            $origin = AsignacionCama::query()->forHospital($hospitalId)
                ->where('hospitalizacion_id', $stayId)->whereNull('liberada_en')
                ->lockForUpdate()->firstOrFail();
            if ((int) $origin->cama_id === $destinationBedId) {
                throw new ClinicalWorkflowException('transfer_destination_is_origin', 'La cama destino debe ser diferente a la cama actual.');
            }

            $destination = Cama::query()->forHospital($hospitalId)->whereKey($destinationBedId)
                ->lockForUpdate()->with('habitacion')->firstOrFail();
            $this->assertBedAvailable($hospitalId, $destination, $stay);

            $transfer = new TrasladoHospitalario;
            $transfer->forceFill([
                'hospital_id' => $hospitalId,
                'hospitalizacion_id' => $stayId,
                'asignacion_origen_id' => $origin->getKey(),
                'cama_destino_id' => $destinationBedId,
                'solicitado_por_user_id' => $actor->getKey(),
                'estado' => 'solicitado',
                'motivo' => $reason,
                'solicitado_en' => now(),
            ])->save();
            $destination->forceFill(['estado' => 'reservada'])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_transfer_requested', $transfer, null, [
                'hospitalizacion_id' => $stayId,
                'cama_origen_id' => $origin->cama_id,
                'cama_destino_id' => $destinationBedId,
            ]);
            $this->audit->recordPatientAccess($hospitalId, $stay->episodio, $actor, TrasladoHospitalario::class, $transfer->getKey(), 'creacion');

            return $transfer->load('asignacionOrigen.cama.habitacion', 'camaDestino.habitacion');
        });
    }

    public function acceptTransfer(int $hospitalId, int $transferId, User $actor): TrasladoHospitalario
    {
        return DB::transaction(function () use ($hospitalId, $transferId, $actor): TrasladoHospitalario {
            $transfer = TrasladoHospitalario::query()->forHospital($hospitalId)
                ->whereKey($transferId)->lockForUpdate()->with('hospitalizacion.episodio')->firstOrFail();
            if ($transfer->estado->value !== 'solicitado') {
                throw new ClinicalWorkflowException('inpatient_transfer_not_pending', 'Solo se aceptan traslados solicitados.');
            }
            Cama::query()->forHospital($hospitalId)->whereKey($transfer->cama_destino_id)
                ->lockForUpdate()->where('estado', 'reservada')->firstOrFail();
            $transfer->forceFill([
                'estado' => 'aceptado',
                'aceptado_por_user_id' => $actor->getKey(),
                'aceptado_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_transfer_accepted', $transfer, [
                'estado' => 'solicitado',
            ], ['estado' => 'aceptado']);
            $this->audit->recordPatientAccess($hospitalId, $transfer->hospitalizacion->episodio, $actor, TrasladoHospitalario::class, $transfer->getKey(), 'actualizacion');

            return $transfer->fresh()->load('asignacionOrigen.cama.habitacion', 'camaDestino.habitacion');
        });
    }

    public function completeTransfer(int $hospitalId, int $transferId, User $actor): TrasladoHospitalario
    {
        return DB::transaction(function () use ($hospitalId, $transferId, $actor): TrasladoHospitalario {
            $transfer = TrasladoHospitalario::query()->forHospital($hospitalId)
                ->whereKey($transferId)->lockForUpdate()
                ->with(['hospitalizacion.episodio', 'asignacionOrigen'])->firstOrFail();
            if ($transfer->estado->value !== 'aceptado') {
                throw new ClinicalWorkflowException('inpatient_transfer_not_accepted', 'Solo se completan traslados aceptados.');
            }
            $stay = Hospitalizacion::query()->forHospital($hospitalId)->whereKey($transfer->hospitalizacion_id)
                ->lockForUpdate()->firstOrFail();
            if ($stay->estado->value !== 'admitida') {
                throw new ClinicalWorkflowException('inpatient_stay_not_active', 'La internación dejó de estar activa.');
            }
            $origin = AsignacionCama::query()->forHospital($hospitalId)
                ->whereKey($transfer->asignacion_origen_id)
                ->where('hospitalizacion_id', $stay->getKey())
                ->whereNull('liberada_en')->lockForUpdate()->firstOrFail();

            $bedIds = [(int) $origin->cama_id, (int) $transfer->cama_destino_id];
            sort($bedIds);
            $beds = Cama::query()->forHospital($hospitalId)->whereIn('id', $bedIds)
                ->orderBy('id')->lockForUpdate()->with('habitacion')->get()->keyBy('id');
            $destination = $beds->get($transfer->cama_destino_id);
            if ($destination === null || $destination->estado !== 'reservada'
                || $destination->asignacionesActivas()->exists()) {
                throw new ClinicalWorkflowException('transfer_destination_unavailable', 'La cama reservada ya no está disponible.');
            }
            $this->assertCompatibleService($stay, $destination);

            $this->releaseAssignment($origin, $actor, 'Traslado hospitalario #'.$transfer->getKey());
            $destination->forceFill(['estado' => 'disponible'])->save();
            $newAssignment = new AsignacionCama;
            $newAssignment->forceFill([
                'hospital_id' => $hospitalId,
                'hospitalizacion_id' => $stay->getKey(),
                'cama_id' => $destination->getKey(),
                'asignada_por_user_id' => $actor->getKey(),
                'asignada_en' => now(),
            ])->save();
            $transfer->forceFill([
                'estado' => 'completado',
                'completado_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_transfer_completed', $transfer, [
                'cama_origen_id' => $origin->cama_id,
                'estado' => 'aceptado',
            ], [
                'cama_destino_id' => $destination->getKey(),
                'asignacion_destino_id' => $newAssignment->getKey(),
                'estado' => 'completado',
            ]);
            $this->audit->recordPatientAccess($hospitalId, $stay->episodio, $actor, TrasladoHospitalario::class, $transfer->getKey(), 'actualizacion');

            return $transfer->fresh()->load('asignacionOrigen.cama.habitacion', 'camaDestino.habitacion');
        });
    }

    public function cancelTransfer(int $hospitalId, int $transferId, string $reason, User $actor): TrasladoHospitalario
    {
        return DB::transaction(function () use ($hospitalId, $transferId, $reason, $actor): TrasladoHospitalario {
            $transfer = TrasladoHospitalario::query()->forHospital($hospitalId)
                ->whereKey($transferId)->lockForUpdate()->with('hospitalizacion.episodio')->firstOrFail();
            if (! in_array($transfer->estado->value, ['solicitado', 'aceptado'], true)) {
                throw new ClinicalWorkflowException('inpatient_transfer_not_cancellable', 'El traslado ya es terminal.');
            }
            $destination = Cama::query()->forHospital($hospitalId)->whereKey($transfer->cama_destino_id)
                ->lockForUpdate()->firstOrFail();
            $before = ['estado' => $transfer->estado->value];
            $transfer->forceFill(['estado' => 'cancelado'])->save();
            if ($destination->estado === 'reservada'
                && ! TrasladoHospitalario::query()->forHospital($hospitalId)
                    ->where('cama_destino_id', $destination->getKey())
                    ->whereIn('estado', ['solicitado', 'aceptado'])->exists()) {
                $destination->forceFill(['estado' => 'disponible'])->save();
            }
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_transfer_cancelled', $transfer, $before, [
                'estado' => 'cancelado',
                'motivo' => $reason,
            ]);
            $this->audit->recordPatientAccess($hospitalId, $transfer->hospitalizacion->episodio, $actor, TrasladoHospitalario::class, $transfer->getKey(), 'actualizacion');

            return $transfer->fresh()->load('asignacionOrigen.cama.habitacion', 'camaDestino.habitacion');
        });
    }

    public function discharge(int $hospitalId, int $stayId, array $data, User $actor): AltaHospitalaria
    {
        return DB::transaction(function () use ($hospitalId, $stayId, $data, $actor): AltaHospitalaria {
            $stay = Hospitalizacion::query()->forHospital($hospitalId)->whereKey($stayId)
                ->lockForUpdate()->with('episodio')->firstOrFail();
            if ($stay->estado->value !== 'admitida') {
                throw new ClinicalWorkflowException('inpatient_stay_not_active', 'La internación ya está cerrada.');
            }
            if (TrasladoHospitalario::query()->forHospital($hospitalId)
                ->where('hospitalizacion_id', $stayId)->whereIn('estado', ['solicitado', 'aceptado'])->exists()) {
                throw new ClinicalWorkflowException('inpatient_transfer_pending', 'Cancele o complete el traslado antes del alta.');
            }

            $doctor = $this->staff->doctor($hospitalId, $actor);
            $now = now();
            $discharge = new AltaHospitalaria;
            $discharge->forceFill([
                'hospital_id' => $hospitalId,
                'hospitalizacion_id' => $stayId,
                'responsable_medico_id' => $doctor->getKey(),
                'registrado_por_user_id' => $actor->getKey(),
                'destino' => $data['destino'],
                'instrucciones' => $data['instrucciones'],
                'alta_en' => $now,
            ])->save();

            $stay->forceFill([
                'estado' => 'alta',
                'alta_en' => $now,
            ])->save();
            $activeAssignment = AsignacionCama::query()->forHospital($hospitalId)
                ->where('hospitalizacion_id', $stayId)->whereNull('liberada_en')
                ->lockForUpdate()->first();
            if ($activeAssignment !== null) {
                $this->releaseAssignment($activeAssignment, $actor, 'Alta hospitalaria #'.$discharge->getKey());
                $this->audit->recordOperation($hospitalId, $actor, 'inpatient_bed_released', $activeAssignment, [
                    'cama_id' => $activeAssignment->cama_id,
                ], ['motivo' => 'alta_hospitalaria']);
            }

            $episode = EpisodioClinico::query()->forHospital($hospitalId)
                ->whereKey($stay->episodio_clinico_id)->lockForUpdate()->firstOrFail();
            if ($episode->estado === EpisodioEstado::Abierto) {
                $episode->forceFill([
                    'estado' => 'completado',
                    'cerrado_en' => $now,
                ])->save();
            }
            $this->audit->recordOperation($hospitalId, $actor, 'inpatient_discharged', $discharge, null, [
                'hospitalizacion_id' => $stayId,
                'destino' => $discharge->destino,
                'episodio_clinico_id' => $episode->getKey(),
            ]);
            $this->audit->recordPatientAccess($hospitalId, $episode, $actor, AltaHospitalaria::class, $discharge->getKey(), 'creacion');

            $emergency = EmergenciaIngreso::query()->forHospital($hospitalId)
                ->where('episodio_clinico_id', $episode->getKey())->first();
            if ($emergency !== null && $emergency->estado === EmergenciaEstado::Admitido) {
                $this->emergencies->transition(
                    $hospitalId,
                    (int) $emergency->getKey(),
                    EmergenciaEstado::Alta->value,
                    'Alta hospitalaria registrada.',
                    $actor,
                );
            }

            return $discharge->load('responsableMedico.personal', 'hospitalizacion');
        });
    }

    private function assertBedAvailable(int $hospitalId, Cama $bed, Hospitalizacion $stay): void
    {
        $bed->loadMissing('habitacion');
        if ($bed->estado !== 'disponible'
            || $bed->asignacionesActivas()->exists()
            || $bed->habitacion->estado !== 'activa') {
            throw new ClinicalWorkflowException('bed_unavailable', 'La cama no está disponible para asignación.');
        }
        if (TrasladoHospitalario::query()->forHospital($hospitalId)
            ->where('cama_destino_id', $bed->getKey())->whereIn('estado', ['solicitado', 'aceptado'])->exists()) {
            throw new ClinicalWorkflowException('bed_reserved_for_transfer', 'La cama está reservada para un traslado pendiente.');
        }
        $this->assertCompatibleService($stay, $bed);
    }

    private function assertCompatibleService(Hospitalizacion $stay, Cama $bed): void
    {
        $roomServiceId = $bed->habitacion?->servicio_hospitalario_id;
        if ($stay->servicio_hospitalario_id !== null && $roomServiceId !== null
            && (int) $stay->servicio_hospitalario_id !== (int) $roomServiceId) {
            throw new ClinicalWorkflowException('bed_service_mismatch', 'La cama pertenece a un servicio distinto al de la internación.');
        }
    }

    private function releaseAssignment(AsignacionCama $assignment, User $actor, string $reason): void
    {
        $assignment->forceFill([
            'liberada_por_user_id' => $actor->getKey(),
            'liberada_en' => now(),
            'motivo_liberacion' => $reason,
        ])->save();
    }
}
