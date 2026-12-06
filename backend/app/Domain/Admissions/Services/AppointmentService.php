<?php

namespace App\Domain\Admissions\Services;

use App\Domain\Administration\Models\HorarioAtencion;
use App\Domain\Administration\Models\Sede;
use App\Domain\Admissions\Enums\CitaEstado;
use App\Domain\Admissions\Exceptions\AdmissionConflictException;
use App\Domain\Admissions\Models\Cita;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Domain\PatientRegistry\Enums\PacienteEstado;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AppointmentService
{
    private const BOOKING_STATES = [
        CitaEstado::Programada,
        CitaEstado::Confirmada,
        CitaEstado::Registrada,
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function availability(int $hospitalId, array $filters): array
    {
        $site = Sede::query()->whereKey($hospitalId)->firstOrFail();
        $this->assertActiveHospital($site);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $filters['fecha'], $site->zona_horaria);

        $schedules = HorarioAtencion::query()
            ->forHospital($hospitalId)
            ->where('estado', 'activo')
            ->where('dia_semana', $date->dayOfWeek)
            ->whereDate('vigente_desde', '<=', $date->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('vigente_hasta')
                ->orWhereDate('vigente_hasta', '>=', $date->toDateString()))
            ->when(isset($filters['medico_id']), fn (Builder $query) => $query->where('medico_id', $filters['medico_id']))
            ->when(isset($filters['especialidad_id']), fn (Builder $query) => $query->where('especialidad_id', $filters['especialidad_id']))
            ->when(isset($filters['servicio_hospitalario_id']), fn (Builder $query) => $query->where('servicio_hospitalario_id', $filters['servicio_hospitalario_id']))
            ->with(['medico.personal', 'especialidad', 'servicio', 'asignacionConsultorio.consultorio'])
            ->get();

        $slots = [];
        foreach ($schedules as $schedule) {
            if ($schedule->medico?->estado !== 'activo'
                || ! $schedule->especialidad?->activa
                || $schedule->servicio?->estado !== 'activo'
                || ($schedule->asignacionConsultorio !== null && $schedule->asignacionConsultorio->estado !== 'activa')) {
                continue;
            }

            $scheduleStart = CarbonImmutable::parse($date->toDateString().' '.$schedule->hora_inicio, $site->zona_horaria);
            $scheduleEnd = CarbonImmutable::parse($date->toDateString().' '.$schedule->hora_fin, $site->zona_horaria);
            $duration = (int) $schedule->duracion_turno_minutos;

            for ($start = $scheduleStart; $start->addMinutes($duration)->lessThanOrEqualTo($scheduleEnd); $start = $start->addMinutes($duration)) {
                if ($start->isPast()) {
                    continue;
                }

                $end = $start->addMinutes($duration);
                if (! $this->assignmentAvailable($schedule, $start, $end)) {
                    continue;
                }

                $capacityUsed = $this->capacityUsed($hospitalId, $schedule, $start->utc(), $end->utc());
                if ($capacityUsed >= (int) $schedule->capacidad) {
                    continue;
                }

                $slots[] = [
                    'horario_atencion_id' => (int) $schedule->getKey(),
                    'medico_id' => (int) $schedule->medico_id,
                    'especialidad_id' => (int) $schedule->especialidad_id,
                    'servicio_hospitalario_id' => (int) $schedule->servicio_hospitalario_id,
                    'medico' => trim(($schedule->medico?->personal?->nombres ?? '').' '.($schedule->medico?->personal?->apellidos ?? '')),
                    'especialidad' => $schedule->especialidad?->nombre,
                    'servicio' => $schedule->servicio?->nombre,
                    'consultorio' => $schedule->asignacionConsultorio?->consultorio?->nombre,
                    'inicia_en' => $start->toIso8601String(),
                    'termina_en' => $end->toIso8601String(),
                    'capacidad_disponible' => (int) $schedule->capacidad - $capacityUsed,
                ];
            }
        }

        return $slots;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function search(int $hospitalId, array $filters): LengthAwarePaginator
    {
        $query = Cita::query()
            ->forHospital($hospitalId)
            ->with(['paciente', 'medico.personal', 'especialidad', 'servicio', 'horario.asignacionConsultorio.consultorio']);

        foreach (['paciente_id', 'medico_id', 'estado'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['fecha'])) {
            $site = Sede::query()->whereKey($hospitalId)->firstOrFail();
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $filters['fecha'], $site->zona_horaria);
            $query->where('inicia_en', '>=', $start->startOfDay()->utc())
                ->where('inicia_en', '<', $start->addDay()->startOfDay()->utc());
        }

        return $query->orderBy('inicia_en')->paginate(min((int) ($filters['per_page'] ?? 25), 100));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $hospitalId, array $data, User $actor): Cita
    {
        return DB::transaction(function () use ($hospitalId, $data, $actor): Cita {
            $schedule = $this->lockSchedule(
                $hospitalId,
                (int) $data['horario_atencion_id'],
                (int) $data['paciente_id'],
            );
            [$start, $end] = $this->resolveSlot($hospitalId, $schedule, $data['fecha'], $data['hora_inicio']);
            $patient = Paciente::query()->whereKey($data['paciente_id'])->firstOrFail();
            if ($patient->fusionado_en_paciente_id !== null || $patient->estado !== PacienteEstado::Activo) {
                throw new AdmissionConflictException(
                    'patient_identity_merged',
                    'La cita debe asociarse al expediente vigente del paciente.',
                );
            }
            $this->assertCapacity($hospitalId, $schedule, $start, $end, null, (int) $patient->getKey());

            $appointment = new Cita;
            $appointment->forceFill([
                'hospital_id' => $hospitalId,
                'paciente_id' => $patient->getKey(),
                'medico_id' => $schedule->medico_id,
                'especialidad_id' => $schedule->especialidad_id,
                'servicio_hospitalario_id' => $schedule->servicio_hospitalario_id,
                'horario_atencion_id' => $schedule->getKey(),
                'registrado_por_user_id' => $actor->getKey(),
                'inicia_en' => $start,
                'termina_en' => $end,
                'estado' => CitaEstado::Programada,
                'motivo' => $data['motivo'] ?? null,
                'observaciones' => $data['observaciones'] ?? null,
                'motivo_cancelacion' => null,
            ])->save();

            $this->audit($hospitalId, $actor, 'appointment_created', $appointment, null, [
                'estado' => CitaEstado::Programada->value,
                'horario_atencion_id' => $schedule->getKey(),
                'inicia_en' => $start->toIso8601String(),
                'termina_en' => $end->toIso8601String(),
            ]);

            return $this->loadAppointment($appointment);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function reschedule(int $hospitalId, int $appointmentId, array $data, User $actor): Cita
    {
        return DB::transaction(function () use ($hospitalId, $appointmentId, $data, $actor): Cita {
            $appointment = Cita::query()
                ->forHospital($hospitalId)
                ->whereKey($appointmentId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($appointment->estado, [CitaEstado::Programada, CitaEstado::Confirmada], true)) {
                throw new AdmissionConflictException(
                    'appointment_state_conflict',
                    'Solo se pueden reprogramar citas programadas o confirmadas.',
                );
            }

            $schedule = $this->lockSchedule(
                $hospitalId,
                (int) $data['horario_atencion_id'],
                (int) $appointment->paciente_id,
            );
            [$start, $end] = $this->resolveSlot($hospitalId, $schedule, $data['fecha'], $data['hora_inicio']);
            $this->assertCapacity(
                $hospitalId,
                $schedule,
                $start,
                $end,
                $appointmentId,
                (int) $appointment->paciente_id,
            );
            $before = [
                'horario_atencion_id' => $appointment->horario_atencion_id,
                'inicia_en' => $appointment->inicia_en?->toIso8601String(),
                'termina_en' => $appointment->termina_en?->toIso8601String(),
                'estado' => $appointment->estado->value,
            ];

            $appointment->forceFill([
                'medico_id' => $schedule->medico_id,
                'especialidad_id' => $schedule->especialidad_id,
                'servicio_hospitalario_id' => $schedule->servicio_hospitalario_id,
                'horario_atencion_id' => $schedule->getKey(),
                'inicia_en' => $start,
                'termina_en' => $end,
            ])->save();

            $this->audit($hospitalId, $actor, 'appointment_rescheduled', $appointment, $before, [
                'horario_atencion_id' => $schedule->getKey(),
                'inicia_en' => $start->toIso8601String(),
                'termina_en' => $end->toIso8601String(),
                'estado' => $appointment->estado->value,
            ]);

            return $this->loadAppointment($appointment);
        });
    }

    public function confirm(int $hospitalId, int $appointmentId, User $actor): Cita
    {
        return $this->transitionAppointment(
            $hospitalId,
            $appointmentId,
            [CitaEstado::Programada],
            CitaEstado::Confirmada,
            'appointment_confirmed',
            $actor,
        );
    }

    public function cancel(int $hospitalId, int $appointmentId, string $reason, User $actor): Cita
    {
        return DB::transaction(function () use ($hospitalId, $appointmentId, $reason, $actor): Cita {
            $appointment = Cita::query()->forHospital($hospitalId)->whereKey($appointmentId)->lockForUpdate()->firstOrFail();
            if (! in_array($appointment->estado, [CitaEstado::Programada, CitaEstado::Confirmada], true)) {
                throw new AdmissionConflictException(
                    'appointment_state_conflict',
                    'Solo se pueden cancelar citas programadas o confirmadas.',
                );
            }

            $before = ['estado' => $appointment->estado->value];
            $appointment->forceFill([
                'estado' => CitaEstado::Cancelada,
                'motivo_cancelacion' => $reason,
            ])->save();
            $this->audit($hospitalId, $actor, 'appointment_cancelled', $appointment, $before, [
                'estado' => CitaEstado::Cancelada->value,
                'motivo_registrado' => true,
            ]);

            return $this->loadAppointment($appointment);
        });
    }

    public function markAttended(int $hospitalId, int $appointmentId, User $actor): Cita
    {
        return $this->transitionAppointment(
            $hospitalId,
            $appointmentId,
            [CitaEstado::Registrada],
            CitaEstado::Completada,
            'appointment_attended',
            $actor,
        );
    }

    public function markNoShow(int $hospitalId, int $appointmentId, User $actor): Cita
    {
        return $this->transitionAppointment(
            $hospitalId,
            $appointmentId,
            [CitaEstado::Programada, CitaEstado::Confirmada],
            CitaEstado::Ausente,
            'appointment_no_show',
            $actor,
        );
    }

    private function transitionAppointment(
        int $hospitalId,
        int $appointmentId,
        array $allowed,
        CitaEstado $next,
        string $action,
        User $actor,
    ): Cita {
        return DB::transaction(function () use ($hospitalId, $appointmentId, $allowed, $next, $action, $actor): Cita {
            $appointment = Cita::query()->forHospital($hospitalId)->whereKey($appointmentId)->lockForUpdate()->firstOrFail();
            if (! in_array($appointment->estado, $allowed, true)) {
                throw new AdmissionConflictException(
                    'appointment_state_conflict',
                    'La cita no permite la transición solicitada.',
                );
            }

            $before = ['estado' => $appointment->estado->value];
            $appointment->forceFill(['estado' => $next])->save();
            $this->audit($hospitalId, $actor, $action, $appointment, $before, ['estado' => $next->value]);

            return $this->loadAppointment($appointment);
        });
    }

    private function lockSchedule(int $hospitalId, int $scheduleId, ?int $patientId = null): HorarioAtencion
    {
        $schedule = HorarioAtencion::query()
            ->forHospital($hospitalId)
            ->whereKey($scheduleId)
            ->firstOrFail();

        $keys = [
            'appointment:doctor:'.$hospitalId.':'.$schedule->medico_id,
            'appointment:schedule:'.$hospitalId.':'.$schedule->getKey(),
        ];
        $roomId = $schedule->asignacionConsultorio?->consultorio_id;
        if ($roomId !== null) {
            $keys[] = 'appointment:room:'.$hospitalId.':'.$roomId;
        }
        if ($patientId !== null) {
            $keys[] = 'appointment:patient:'.$patientId;
        }
        sort($keys);
        foreach ($keys as $key) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
        }

        return HorarioAtencion::query()
            ->forHospital($hospitalId)
            ->whereKey($scheduleId)
            ->lockForUpdate()
            ->with(['medico', 'especialidad', 'servicio', 'asignacionConsultorio.consultorio'])
            ->firstOrFail();
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function resolveSlot(
        int $hospitalId,
        HorarioAtencion $schedule,
        string $date,
        string $time,
    ): array {
        $site = Sede::query()->whereKey($hospitalId)->firstOrFail();
        $this->assertActiveHospital($site);
        $slotStart = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$time, $site->zona_horaria);
        $slotEnd = $slotStart->addMinutes((int) $schedule->duracion_turno_minutos);
        $scheduleStart = CarbonImmutable::parse($date.' '.$schedule->hora_inicio, $site->zona_horaria);
        $scheduleEnd = CarbonImmutable::parse($date.' '.$schedule->hora_fin, $site->zona_horaria);
        $offsetMinutes = $scheduleStart->diffInMinutes($slotStart, false);
        if ($schedule->estado !== 'activo'
            || $schedule->medico?->estado !== 'activo'
            || ! $schedule->especialidad?->activa
            || $schedule->servicio?->estado !== 'activo'
            || ($schedule->asignacionConsultorio !== null && $schedule->asignacionConsultorio->estado !== 'activa')
            || ! $this->assignmentAvailable($schedule, $slotStart, $slotEnd)
            || $slotStart->dayOfWeek !== (int) $schedule->dia_semana
            || $date < $schedule->vigente_desde->toDateString()
            || ($schedule->vigente_hasta !== null && $date > $schedule->vigente_hasta->toDateString())
            || $slotStart->lessThan($scheduleStart)
            || $slotEnd->greaterThan($scheduleEnd)
            || $offsetMinutes < 0
            || $offsetMinutes % (int) $schedule->duracion_turno_minutos !== 0) {
            throw new AdmissionConflictException(
                'appointment_slot_unavailable',
                'El horario solicitado no pertenece a una disponibilidad activa.',
            );
        }

        return [$slotStart->utc(), $slotEnd->utc()];
    }

    private function assignmentAvailable(
        HorarioAtencion $schedule,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): bool {
        $assignment = $schedule->asignacionConsultorio;

        return $assignment === null
            || (! $assignment->inicia_en->greaterThan($start)
                && ($assignment->termina_en === null || ! $assignment->termina_en->lessThan($end)));
    }

    private function assertActiveHospital(Sede $site): void
    {
        if ($site->estado !== 'activa') {
            throw new AdmissionConflictException(
                'hospital_inactive',
                'La sede no está activa para gestionar citas.',
            );
        }
    }

    private function assertCapacity(
        int $hospitalId,
        HorarioAtencion $schedule,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?int $ignoreAppointmentId = null,
        ?int $patientId = null,
    ): void {
        $overlapping = Cita::query()
            ->forHospital($hospitalId)
            ->whereIn('estado', array_map(static fn (CitaEstado $state): string => $state->value, self::BOOKING_STATES))
            ->where('inicia_en', '<', $end)
            ->where('termina_en', '>', $start)
            ->where(function (Builder $query) use ($schedule): void {
                $query->where('medico_id', $schedule->medico_id);
                $roomId = $schedule->asignacionConsultorio?->consultorio_id;
                if ($roomId !== null) {
                    $query->orWhereHas('horario.asignacionConsultorio', fn (Builder $assignment) => $assignment
                        ->where('consultorio_id', $roomId));
                }
            })
            ->when($ignoreAppointmentId !== null, fn (Builder $query) => $query->where('id', '<>', $ignoreAppointmentId))
            ->get(['id', 'horario_atencion_id']);

        $scheduleId = (int) $schedule->getKey();
        $patientConflict = $patientId !== null && Cita::query()
            ->where('paciente_id', $patientId)
            ->whereIn('estado', array_map(static fn (CitaEstado $state): string => $state->value, self::BOOKING_STATES))
            ->where('inicia_en', '<', $end)
            ->where('termina_en', '>', $start)
            ->when($ignoreAppointmentId !== null, fn (Builder $query) => $query->where('id', '<>', $ignoreAppointmentId))
            ->exists();
        $sameSchedule = $overlapping->filter(
            static fn (Cita $appointment): bool => (int) $appointment->horario_atencion_id === $scheduleId,
        )->count();
        $otherScheduleConflict = $overlapping->contains(
            static fn (Cita $appointment): bool => (int) $appointment->horario_atencion_id !== $scheduleId,
        );

        if ($patientConflict || $otherScheduleConflict || $sameSchedule >= (int) $schedule->capacidad) {
            throw new AdmissionConflictException(
                'appointment_time_conflict',
                'El profesional o el horario ya alcanzó su capacidad para ese intervalo.',
            );
        }
    }

    private function capacityUsed(
        int $hospitalId,
        HorarioAtencion $schedule,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): int {
        $overlapping = Cita::query()
            ->forHospital($hospitalId)
            ->whereIn('estado', array_map(static fn (CitaEstado $state): string => $state->value, self::BOOKING_STATES))
            ->where('inicia_en', '<', $end)
            ->where('termina_en', '>', $start)
            ->where(function (Builder $query) use ($schedule): void {
                $query->where('medico_id', $schedule->medico_id);
                $roomId = $schedule->asignacionConsultorio?->consultorio_id;
                if ($roomId !== null) {
                    $query->orWhereHas('horario.asignacionConsultorio', fn (Builder $assignment) => $assignment
                        ->where('consultorio_id', $roomId));
                }
            })
            ->get(['horario_atencion_id']);

        $scheduleId = (int) $schedule->getKey();
        if ($overlapping->contains(
            static fn (Cita $appointment): bool => (int) $appointment->horario_atencion_id !== $scheduleId,
        )) {
            return (int) $schedule->capacidad;
        }

        return $overlapping->count();
    }

    private function loadAppointment(Cita $appointment): Cita
    {
        return $appointment->refresh()->load([
            'paciente',
            'medico.personal',
            'especialidad',
            'servicio',
            'horario.asignacionConsultorio.consultorio',
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function audit(
        int $hospitalId,
        User $actor,
        string $action,
        Cita $appointment,
        ?array $before,
        array $after,
    ): void {
        $audit = new AuditoriaOperacion;
        $audit->forceFill([
            'hospital_id' => $hospitalId,
            'actor_user_id' => $actor->getKey(),
            'accion' => $action,
            'entidad_tipo' => Cita::class,
            'entidad_id' => $appointment->getKey(),
            'estado_anterior' => $before,
            'estado_nuevo' => $after,
            'correlation_id' => (string) Str::uuid(),
            'ip_address' => null,
            'user_agent' => null,
            'ocurrido_en' => now(),
        ])->save();
    }
}
