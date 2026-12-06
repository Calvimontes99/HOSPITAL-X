<?php

namespace App\Domain\Admissions\Services;

use App\Domain\Administration\Models\Consultorio;
use App\Domain\Administration\Models\Sede;
use App\Domain\Admissions\Enums\FichaEstado;
use App\Domain\Admissions\Exceptions\AdmissionConflictException;
use App\Domain\Admissions\Models\EstadoAtencion;
use App\Domain\Admissions\Models\Turno;
use App\Domain\Admissions\Models\TurnoLlamado;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QueueTurnService
{
    private const TRANSITIONS = [
        'waiting' => ['called', 'cancelled', 'no_show'],
        'called' => ['in_service', 'cancelled', 'no_show'],
        'in_service' => ['completed'],
    ];

    public function call(int $hospitalId, int $turnId, ?int $consultorioId, User $actor): Turno
    {
        return DB::transaction(function () use ($hospitalId, $turnId, $consultorioId, $actor): Turno {
            $turn = $this->lockTurn($hospitalId, $turnId);
            $currentState = $turn->estadoAtencion->codigo;
            if (! in_array($currentState, ['waiting', 'called'], true)) {
                throw new AdmissionConflictException(
                    'turn_state_conflict',
                    'Solo se pueden llamar turnos en espera o volver a llamar uno ya anunciado.',
                );
            }

            $consultorio = null;
            if ($consultorioId !== null) {
                $consultorio = Consultorio::query()
                    ->forHospital($hospitalId)
                    ->whereKey($consultorioId)
                    ->where('estado', 'activo')
                    ->firstOrFail();

                if ($consultorio->servicio_hospitalario_id !== null
                    && (int) $consultorio->servicio_hospitalario_id !== (int) $turn->cola->servicio_hospitalario_id) {
                    throw new AdmissionConflictException(
                        'turn_destination_service_mismatch',
                        'El consultorio no corresponde al servicio de la cola.',
                    );
                }
            }

            $sequence = (int) $turn->llamados()->max('secuencia') + 1;
            $call = new TurnoLlamado;
            $call->forceFill([
                'hospital_id' => $hospitalId,
                'turno_id' => $turn->getKey(),
                'pantalla_digital_id' => null,
                'consultorio_id' => $consultorio?->getKey(),
                'llamado_por_user_id' => $actor->getKey(),
                'secuencia' => $sequence,
                'resultado' => $currentState === 'called' ? 'rellamado' : 'anunciado',
                'llamado_en' => now(),
            ])->save();

            if ($currentState === 'waiting') {
                $this->setState($turn, 'called');
                $this->audit($hospitalId, $actor, 'turn_called', $turn, [
                    'estado' => 'waiting',
                ], [
                    'estado' => 'called',
                    'secuencia' => $sequence,
                    'consultorio_id' => $consultorio?->getKey(),
                ]);
            } else {
                $this->audit($hospitalId, $actor, 'turn_recalled', $turn, [
                    'estado' => 'called',
                ], [
                    'estado' => 'called',
                    'secuencia' => $sequence,
                    'consultorio_id' => $consultorio?->getKey(),
                ]);
            }

            return $this->loadTurn($turn);
        });
    }

    public function transition(int $hospitalId, int $turnId, string $nextState, User $actor): Turno
    {
        return DB::transaction(function () use ($hospitalId, $turnId, $nextState, $actor): Turno {
            $turn = $this->lockTurn($hospitalId, $turnId);
            $previousState = $turn->estadoAtencion->codigo;
            if (! in_array($nextState, self::TRANSITIONS[$previousState] ?? [], true)) {
                throw new AdmissionConflictException(
                    'turn_state_transition_invalid',
                    'La transición de estado solicitada no está permitida.',
                );
            }

            $this->setState($turn, $nextState);
            if ($nextState === 'in_service') {
                $turn->forceFill(['iniciado_en' => now()])->save();
                $turn->ficha->forceFill(['estado' => FichaEstado::EnAtencion])->save();
            } elseif ($nextState === 'completed') {
                $turn->forceFill(['finalizado_en' => now()])->save();
            } elseif ($nextState === 'no_show' && $previousState === 'called') {
                $lastCall = $turn->llamados()->latest('secuencia')->first();
                $outcome = new TurnoLlamado;
                $outcome->forceFill([
                    'hospital_id' => $hospitalId,
                    'turno_id' => $turn->getKey(),
                    'pantalla_digital_id' => null,
                    'consultorio_id' => $lastCall?->consultorio_id,
                    'llamado_por_user_id' => $actor->getKey(),
                    'secuencia' => (int) $turn->llamados()->max('secuencia') + 1,
                    'resultado' => 'sin_respuesta',
                    'llamado_en' => now(),
                ])->save();
            }

            $this->syncFichaState($turn);
            $this->audit($hospitalId, $actor, 'turn_state_changed', $turn, [
                'estado' => $previousState,
            ], [
                'estado' => $nextState,
            ]);

            return $this->loadTurn($turn);
        });
    }

    public function setPriority(int $hospitalId, int $turnId, int $priority, User $actor): Turno
    {
        return DB::transaction(function () use ($hospitalId, $turnId, $priority, $actor): Turno {
            $turn = $this->lockTurn($hospitalId, $turnId);
            if (! in_array($turn->estadoAtencion->codigo, ['waiting', 'called'], true)) {
                throw new AdmissionConflictException(
                    'turn_state_conflict',
                    'Solo se puede cambiar la prioridad de un turno pendiente de atención.',
                );
            }

            $previous = (int) $turn->prioridad;
            $turn->forceFill(['prioridad' => $priority])->save();
            $this->audit($hospitalId, $actor, 'turn_priority_changed', $turn, [
                'prioridad' => $previous,
            ], [
                'prioridad' => $priority,
            ]);

            return $this->loadTurn($turn);
        });
    }

    public function find(int $hospitalId, int $turnId): Turno
    {
        return Turno::query()->forHospital($hospitalId)->with([
            'ficha.episodio.paciente',
            'cola.configuracion',
            'estadoAtencion',
            'llamados.consultorio',
        ])->whereKey($turnId)->firstOrFail();
    }

    public function waitingScreen(int $hospitalId, array $filters): LengthAwarePaginator
    {
        $site = Sede::query()->whereKey($hospitalId)->firstOrFail();
        $today = now('UTC')->setTimezone($site->zona_horaria)->toDateString();

        return Turno::query()
            ->forHospital($hospitalId)
            ->whereDate('fecha', $today)
            ->whereHas('estadoAtencion', fn (Builder $query) => $query->whereIn('codigo', ['waiting', 'called', 'in_service']))
            ->whereHas('cola', fn (Builder $query) => $query
                ->where('estado', 'activa')
                ->when(isset($filters['servicio_hospitalario_id']), fn (Builder $service) => $service
                    ->where('servicio_hospitalario_id', $filters['servicio_hospitalario_id'])))
            ->with(['ficha', 'cola.configuracion', 'estadoAtencion', 'llamados.consultorio'])
            ->orderByDesc('prioridad')
            ->orderBy('ingresado_en')
            ->paginate(min((int) ($filters['per_page'] ?? 50), 100));
    }

    private function lockTurn(int $hospitalId, int $turnId): Turno
    {
        return Turno::query()
            ->forHospital($hospitalId)
            ->whereKey($turnId)
            ->lockForUpdate()
            ->with(['ficha.turnos.estadoAtencion', 'cola.configuracion', 'estadoAtencion', 'llamados.consultorio'])
            ->firstOrFail();
    }

    private function loadTurn(Turno $turn): Turno
    {
        return $turn->refresh()->load([
            'ficha.episodio.paciente',
            'cola.configuracion',
            'estadoAtencion',
            'llamados.consultorio',
        ]);
    }

    private function setState(Turno $turn, string $stateCode): void
    {
        $state = EstadoAtencion::query()->where('codigo', $stateCode)->firstOrFail();
        $turn->forceFill(['estado_atencion_id' => $state->getKey()])->save();
    }

    private function syncFichaState(Turno $turn): void
    {
        $turns = $turn->ficha->turnos()->with('estadoAtencion')->get();
        $states = $turns->map(fn (Turno $item) => $item->estadoAtencion->codigo);
        if ($states->contains('in_service')) {
            $turn->ficha->forceFill(['estado' => FichaEstado::EnAtencion])->save();

            return;
        }

        if ($states->isEmpty() || $states->contains(fn (string $state): bool => ! in_array($state, ['completed', 'cancelled', 'no_show'], true))) {
            return;
        }

        $ticketState = $states->contains('completed')
            ? FichaEstado::Completada
            : ($states->contains('no_show') ? FichaEstado::Ausente : FichaEstado::Cancelada);
        $turn->ficha->forceFill(['estado' => $ticketState])->save();
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function audit(
        int $hospitalId,
        User $actor,
        string $action,
        Turno $turn,
        ?array $before,
        array $after,
    ): void {
        $audit = new AuditoriaOperacion;
        $audit->forceFill([
            'hospital_id' => $hospitalId,
            'actor_user_id' => $actor->getKey(),
            'accion' => $action,
            'entidad_tipo' => Turno::class,
            'entidad_id' => $turn->getKey(),
            'estado_anterior' => $before,
            'estado_nuevo' => $after,
            'correlation_id' => (string) Str::uuid(),
            'ip_address' => null,
            'user_agent' => null,
            'ocurrido_en' => now(),
        ])->save();
    }
}
