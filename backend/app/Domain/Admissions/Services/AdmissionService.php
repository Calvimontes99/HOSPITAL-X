<?php

namespace App\Domain\Admissions\Services;

use App\Domain\Admissions\Enums\EpisodioTipo;
use App\Domain\Admissions\Exceptions\AdmissionConflictException;
use App\Domain\Admissions\Models\Cita;
use App\Domain\Admissions\Models\ColaAtencion;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Admissions\Models\Ficha;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Domain\Emergency\Models\EmergenciaEvento;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\PatientRegistry\Models\PacienteIdentificacionTemporal;
use App\Domain\PatientRegistry\Services\PatientRegistryService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdmissionService
{
    public function __construct(
        private readonly RegistrarLlegadaService $registrarLlegada,
        private readonly PatientRegistryService $patientRegistry,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function register(int $hospitalId, array $data, User $actor): Ficha
    {
        $appointment = null;
        if (isset($data['cita_id'])) {
            $appointment = Cita::query()
                ->forHospital($hospitalId)
                ->whereKey($data['cita_id'])
                ->firstOrFail();
        }

        if (isset($data['codigo_temporal'])) {
            $temporary = PacienteIdentificacionTemporal::query()
                ->forHospital($hospitalId)
                ->where('codigo_temporal', strtoupper($data['codigo_temporal']))
                ->where('estado', 'activa')
                ->firstOrFail();
            $patientId = (int) $temporary->paciente_id;
        } elseif ($appointment !== null) {
            $patientId = (int) $appointment->paciente_id;
        } else {
            $patientId = (int) $data['paciente_id'];
        }

        if ($appointment !== null && isset($data['paciente_id'])
            && (int) $data['paciente_id'] !== $patientId) {
            throw new AdmissionConflictException(
                'appointment_patient_mismatch',
                'El paciente indicado no corresponde a la cita.',
            );
        }

        if (isset($data['codigo_temporal']) && $appointment !== null
            && $patientId !== (int) $appointment->paciente_id) {
            throw new AdmissionConflictException(
                'appointment_patient_mismatch',
                'La identidad temporal no corresponde al paciente de la cita.',
            );
        }

        $queue = ColaAtencion::query()
            ->forHospital($hospitalId)
            ->whereKey($data['cola_atencion_id'])
            ->where('estado', 'activa')
            ->firstOrFail();

        if ($appointment !== null && $appointment->servicio_hospitalario_id !== null
            && (int) $appointment->servicio_hospitalario_id !== (int) $queue->servicio_hospitalario_id) {
            throw new AdmissionConflictException(
                'appointment_queue_service_mismatch',
                'La cola seleccionada no corresponde al servicio de la cita.',
            );
        }

        $type = EpisodioTipo::tryFrom($data['tipo']) ?? throw new AdmissionConflictException(
            'invalid_admission_type',
            'El tipo de atención indicado no está permitido.',
        );

        return DB::transaction(function () use ($hospitalId, $patientId, $queue, $appointment, $actor, $type, $data): Ficha {
            $ticket = $this->registrarLlegada->registrar(
                $hospitalId,
                $patientId,
                (int) $queue->getKey(),
                $appointment?->getKey(),
                (int) $actor->getKey(),
                $type,
                $data['motivo_ingreso'] ?? null,
                $data['idempotency_key'],
            );

            if ($type === EpisodioTipo::Emergencia) {
                $episodeId = (int) $ticket->episodio_clinico_id;
                $emergency = EmergenciaIngreso::query()
                    ->forHospital($hospitalId)
                    ->where('episodio_clinico_id', $episodeId)
                    ->first();

                if ($emergency === null) {
                    $now = now('UTC');
                    $emergency = new EmergenciaIngreso;
                    $emergency->forceFill([
                        'hospital_id' => $hospitalId,
                        'episodio_clinico_id' => $episodeId,
                        'registrado_por_user_id' => $actor->getKey(),
                        'modo_llegada' => $data['modo_llegada'] ?? 'otro',
                        'procedencia' => $data['procedencia'] ?? null,
                        'estado' => 'registrado',
                        'llegada_en' => $now,
                        'registrado_en' => $now,
                    ])->save();

                    $event = new EmergenciaEvento;
                    $event->forceFill([
                        'hospital_id' => $hospitalId,
                        'emergencia_ingreso_id' => $emergency->getKey(),
                        'tipo' => 'ingreso_registrado',
                        'estado_anterior' => null,
                        'estado_nuevo' => 'registrado',
                        'servicio_origen_id' => null,
                        'servicio_destino_id' => null,
                        'responsable_anterior_id' => null,
                        'responsable_nuevo_id' => null,
                        'realizado_por_user_id' => $actor->getKey(),
                        'motivo' => null,
                        'detalles' => ['modo_llegada' => $emergency->modo_llegada],
                        'ocurrido_en' => $now,
                    ])->save();

                    $audit = new AuditoriaOperacion;
                    $audit->forceFill([
                        'hospital_id' => $hospitalId,
                        'actor_user_id' => $actor->getKey(),
                        'accion' => 'emergency_intake_registered',
                        'entidad_tipo' => EmergenciaIngreso::class,
                        'entidad_id' => $emergency->getKey(),
                        'estado_anterior' => null,
                        'estado_nuevo' => [
                            'episodio_id' => $episodeId,
                            'estado' => 'registrado',
                            'modo_llegada' => $emergency->modo_llegada,
                        ],
                        'correlation_id' => (string) Str::uuid(),
                        'ip_address' => null,
                        'user_agent' => null,
                        'ocurrido_en' => $now,
                    ])->save();
                }

                if (isset($data['codigo_temporal'])) {
                    $this->patientRegistry->linkEmergency(
                        $hospitalId,
                        $data['codigo_temporal'],
                        (int) $emergency->getKey(),
                        $actor,
                    );
                }
            }

            return $ticket;
        });
    }

    public function find(int $hospitalId, int $episodeId): EpisodioClinico
    {
        return EpisodioClinico::query()
            ->forHospital($hospitalId)
            ->with(['paciente', 'emergencia', 'ficha.turnos.cola.configuracion', 'ficha.turnos.estadoAtencion'])
            ->whereKey($episodeId)
            ->firstOrFail();
    }

    public function findByFicha(int $hospitalId, int $fichaId): Ficha
    {
        return Ficha::query()
            ->forHospital($hospitalId)
            ->with(['episodio.paciente', 'turnos.cola.configuracion', 'turnos.estadoAtencion'])
            ->whereKey($fichaId)
            ->firstOrFail();
    }
}
