<?php

namespace App\Domain\Admissions\Services;

use App\Domain\Administration\Models\Sede;
use App\Domain\Admissions\Enums\CitaEstado;
use App\Domain\Admissions\Enums\EpisodioTipo;
use App\Domain\Admissions\Exceptions\AdmissionConflictException;
use App\Domain\Admissions\Models\Cita;
use App\Domain\Admissions\Models\ColaAtencion;
use App\Domain\Admissions\Models\ConfiguracionTurno;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Admissions\Models\EstadoAtencion;
use App\Domain\Admissions\Models\Ficha;
use App\Domain\Admissions\Models\Turno;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Domain\PatientRegistry\Models\Paciente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RegistrarLlegadaService
{
    public function registrar(
        int $hospitalId,
        int $pacienteId,
        int $colaAtencionId,
        ?int $citaId = null,
        ?int $usuarioId = null,
        EpisodioTipo $tipo = EpisodioTipo::Ambulatorio,
        ?string $motivoIngreso = null,
        ?string $idempotencyKey = null,
    ): Ficha {
        return DB::transaction(function () use (
            $hospitalId,
            $pacienteId,
            $colaAtencionId,
            $citaId,
            $usuarioId,
            $tipo,
            $motivoIngreso,
            $idempotencyKey,
        ): Ficha {
            $sede = Sede::query()
                ->whereKey($hospitalId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($sede->estado !== 'activa') {
                throw new AdmissionConflictException('hospital_inactive', 'No se puede registrar una llegada en una sede inactiva.');
            }
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ['admission:numbering:'.$hospitalId],
            );

            $paciente = Paciente::query()->whereKey($pacienteId)->firstOrFail();

            if ($paciente->fusionado_en_paciente_id !== null) {
                throw new AdmissionConflictException(
                    'patient_identity_merged',
                    'La llegada debe registrarse usando el expediente vigente del paciente.',
                );
            }

            $cola = ColaAtencion::query()
                ->forHospital($hospitalId)
                ->whereKey($colaAtencionId)
                ->where('estado', 'activa')
                ->firstOrFail();

            if ($idempotencyKey !== null) {
                $this->lockIdempotencyKey($hospitalId, $idempotencyKey);
                $existingEpisode = EpisodioClinico::query()
                    ->forHospital($hospitalId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->with(['ficha.turnos'])
                    ->first();

                if ($existingEpisode !== null) {
                    $existingQueueId = $existingEpisode->ficha?->turnos->first()?->cola_atencion_id;
                    if ((int) $existingEpisode->paciente_id !== $pacienteId
                        || ($existingEpisode->cita_id === null ? null : (int) $existingEpisode->cita_id) !== $citaId
                        || $existingEpisode->tipo !== $tipo->value
                        || $existingEpisode->motivo_ingreso !== $motivoIngreso
                        || $existingQueueId === null
                        || (int) $existingQueueId !== $colaAtencionId) {
                        throw new AdmissionConflictException(
                            'idempotency_key_reused',
                            'La clave de idempotencia ya se utilizó con datos distintos.',
                        );
                    }

                    if ($existingEpisode->ficha === null) {
                        throw new AdmissionConflictException(
                            'admission_ticket_missing',
                            'La admisión existente no tiene una ficha asociada.',
                        );
                    }

                    return $existingEpisode->ficha;
                }
            }

            $cita = null;
            if ($citaId !== null) {
                $cita = Cita::query()
                    ->forHospital($hospitalId)
                    ->whereKey($citaId)
                    ->where('paciente_id', $pacienteId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $existingEpisode = EpisodioClinico::query()
                    ->forHospital($hospitalId)
                    ->where('cita_id', $cita->getKey())
                    ->with(['ficha.turnos'])
                    ->first();

                if ($existingEpisode !== null) {
                    if ((int) $existingEpisode->paciente_id !== $pacienteId || $existingEpisode->ficha === null) {
                        throw new AdmissionConflictException(
                            'appointment_patient_mismatch',
                            'La cita ya está asociada a otro paciente.',
                        );
                    }

                    $existingQueueId = $existingEpisode->ficha?->turnos->first()?->cola_atencion_id;
                    if ($existingQueueId !== null && (int) $existingQueueId !== $colaAtencionId) {
                        throw new AdmissionConflictException(
                            'appointment_already_admitted',
                            'La cita ya fue admitida en otra cola de atención.',
                        );
                    }

                    if ($idempotencyKey !== null && $existingEpisode->idempotency_key !== null
                        && $existingEpisode->idempotency_key !== $idempotencyKey) {
                        throw new AdmissionConflictException(
                            'idempotency_key_reused',
                            'La cita ya fue admitida con una clave de idempotencia distinta.',
                        );
                    }

                    return $existingEpisode->ficha;
                }

                if (! in_array($cita->estado, [CitaEstado::Programada, CitaEstado::Confirmada], true)) {
                    throw new AdmissionConflictException(
                        'appointment_state_conflict',
                        'La cita no está en un estado que permita registrar la llegada.',
                    );
                }
            }

            $now = now('UTC');
            $fecha = $now->setTimezone($sede->zona_horaria)->toDateString();
            $correlationId = (string) Str::uuid();

            $episodio = new EpisodioClinico;
            $episodio->hospital_id = $hospitalId;
            $episodio->paciente_id = $pacienteId;
            $episodio->cita_id = $cita?->getKey();
            $episodio->creado_por_user_id = $usuarioId;
            $episodio->codigo_episodio = 'E-'.$correlationId;
            $episodio->idempotency_key = $idempotencyKey;
            $episodio->tipo = $tipo->value;
            $episodio->estado = 'abierto';
            $episodio->iniciado_en = $now;
            $episodio->motivo_ingreso = $motivoIngreso;
            $episodio->save();

            $numeroFicha = ((int) Ficha::query()
                ->forHospital($hospitalId)
                ->whereDate('fecha_emision', $fecha)
                ->max('numero')) + 1;

            $ficha = new Ficha;
            $ficha->hospital_id = $hospitalId;
            $ficha->episodio_clinico_id = $episodio->getKey();
            $ficha->fecha_emision = $fecha;
            $ficha->numero = $numeroFicha;
            $ficha->estado = 'emitida';
            $ficha->emitida_en = $now;
            $ficha->save();

            $configuracion = ConfiguracionTurno::query()
                ->forHospital($hospitalId)
                ->where('cola_atencion_id', $cola->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $reiniciar = $configuracion->reinicio === 'diario'
                && $configuracion->ultima_fecha?->toDateString() !== $fecha;
            $numeroTurno = $reiniciar ? 1 : (int) $configuracion->siguiente_numero;

            $estadoEnEspera = EstadoAtencion::query()
                ->where('codigo', 'waiting')
                ->firstOrFail();

            $turno = new Turno;
            $turno->hospital_id = $hospitalId;
            $turno->ficha_id = $ficha->getKey();
            $turno->cola_atencion_id = $cola->getKey();
            $turno->estado_atencion_id = $estadoEnEspera->getKey();
            $turno->numero_intento = 1;
            $turno->fecha = $fecha;
            $turno->numero = $numeroTurno;
            $turno->prioridad = 0;
            $turno->ingresado_en = $now;
            $turno->save();

            $configuracion->siguiente_numero = $numeroTurno + 1;
            $configuracion->ultima_fecha = $fecha;
            $configuracion->save();

            if ($cita !== null) {
                $cita->estado = CitaEstado::Registrada;
                $cita->save();
            }

            $auditoria = new AuditoriaOperacion;
            $auditoria->hospital_id = $hospitalId;
            $auditoria->actor_user_id = $usuarioId;
            $auditoria->accion = 'registrar_llegada';
            $auditoria->entidad_tipo = EpisodioClinico::class;
            $auditoria->entidad_id = $episodio->getKey();
            $auditoria->estado_nuevo = [
                'episodio_id' => $episodio->getKey(),
                'ficha_id' => $ficha->getKey(),
                'turno_id' => $turno->getKey(),
            ];
            $auditoria->correlation_id = $correlationId;
            $auditoria->ocurrido_en = $now;
            $auditoria->save();

            return $ficha->load(['episodio', 'turnos']);
        });
    }

    private function lockIdempotencyKey(int $hospitalId, string $idempotencyKey): void
    {
        DB::select(
            'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
            ['admission:'.$hospitalId.':'.$idempotencyKey],
        );
    }
}
