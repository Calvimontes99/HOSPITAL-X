<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Admissions\Enums\EpisodioEstado;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Domain\Clinical\Enums\ProtocoloTriajeEstado;
use App\Domain\Clinical\Enums\TriajeEstado;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Models\ProtocoloTriaje;
use App\Domain\Clinical\Models\SignoVital;
use App\Domain\Clinical\Models\Triaje;
use App\Domain\Emergency\Services\EmergencyWorkflowService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TriageService
{
    public function __construct(
        private readonly ClinicalAuditService $audit,
        private readonly ClinicalStaffResolver $staff,
        private readonly TriageProtocolService $protocols,
        private readonly EmergencyWorkflowService $emergencies,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        int $hospitalId,
        int $episodeId,
        array $data,
        string $idempotencyKey,
        User $actor,
    ): Triaje {
        return DB::transaction(function () use ($hospitalId, $episodeId, $data, $idempotencyKey, $actor): Triaje {
            $episode = EpisodioClinico::query()
                ->forHospital($hospitalId)
                ->whereKey($episodeId)
                ->lockForUpdate()
                ->with('paciente')
                ->firstOrFail();
            if ($episode->estado !== EpisodioEstado::Abierto) {
                throw new ClinicalWorkflowException(
                    'triage_episode_not_open',
                    'Solo se puede registrar triaje para un episodio abierto.',
                );
            }

            $fingerprint = ClinicalRequestFingerprint::make([
                'episodio_clinico_id' => $episodeId,
                'data' => $data,
            ]);
            $existing = Triaje::query()
                ->forHospital($hospitalId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->idempotency_hash, $fingerprint)) {
                    throw new ClinicalWorkflowException(
                        'triage_idempotency_key_reused',
                        'La clave de idempotencia ya se utilizó con datos distintos.',
                    );
                }

                $this->recordPatientAccess($hospitalId, $episode, $actor, $existing, 'lectura');

                return $this->loadTriage($existing);
            }

            if (Triaje::query()->forHospital($hospitalId)
                ->where('episodio_clinico_id', $episodeId)
                ->where('estado', TriajeEstado::Pendiente->value)
                ->exists()) {
                throw new ClinicalWorkflowException(
                    'triage_pending_exists',
                    'El episodio ya tiene una evaluación de triaje pendiente.',
                );
            }

            $protocol = ProtocoloTriaje::query()
                ->forHospital($hospitalId)
                ->where('estado', ProtocoloTriajeEstado::Activo->value)
                ->lockForUpdate()
                ->with('niveles')
                ->first();
            if ($protocol === null) {
                throw new ClinicalWorkflowException(
                    'triage_protocol_not_configured',
                    'La sede todavía no tiene un protocolo de triaje institucional activo.',
                );
            }

            if (! $protocol->niveles->contains('nivel_prioridad', (int) $data['nivel_prioridad'])) {
                throw new ClinicalWorkflowException(
                    'triage_priority_not_configured',
                    'El nivel de prioridad no pertenece al protocolo institucional activo.',
                );
            }

            $nurse = $this->staff->nurse($hospitalId, $actor);
            $triage = new Triaje;
            $triage->forceFill([
                'hospital_id' => $hospitalId,
                'protocolo_triaje_id' => $protocol->getKey(),
                'episodio_clinico_id' => $episodeId,
                'enfermero_id' => $nurse->getKey(),
                'registrado_por_user_id' => $actor->getKey(),
                'nivel_prioridad' => $data['nivel_prioridad'],
                'motivo_consulta' => $data['motivo_consulta'],
                'evaluacion' => $data['evaluacion'] ?? null,
                'estado' => TriajeEstado::Pendiente,
                'evaluado_en' => null,
                'idempotency_key' => $idempotencyKey,
                'idempotency_hash' => $fingerprint,
            ])->save();

            foreach ($data['signos_vitales'] ?? [] as $vitalData) {
                $vital = new SignoVital;
                $vital->forceFill([
                    'hospital_id' => $hospitalId,
                    'triaje_id' => $triage->getKey(),
                    'valoracion_enfermeria_id' => null,
                    'registrado_por_user_id' => $actor->getKey(),
                    'tipo' => $vitalData['tipo'],
                    'valor' => $vitalData['valor'],
                    'unidad' => $vitalData['unidad'],
                    'medido_en' => isset($vitalData['medido_en'])
                        ? CarbonImmutable::parse($vitalData['medido_en'])
                        : now(),
                ])->save();
            }

            $this->audit->recordOperation($hospitalId, $actor, 'triage_registered', $triage, null, [
                'episodio_clinico_id' => $episodeId,
                'protocolo_triaje_id' => $protocol->getKey(),
                'nivel_prioridad' => (int) $triage->nivel_prioridad,
                'estado' => TriajeEstado::Pendiente->value,
                'signos_vitales' => count($data['signos_vitales'] ?? []),
            ]);
            if (($data['signos_vitales'] ?? []) !== []) {
                $this->audit->recordOperation($hospitalId, $actor, 'triage_vitals_recorded', $triage, null, [
                    'tipos' => array_values(array_unique(array_column($data['signos_vitales'], 'tipo'))),
                ]);
            }
            $this->recordPatientAccess($hospitalId, $episode, $actor, $triage, 'creacion');
            $this->emergencies->triageStarted($episode, $actor);

            return $this->loadTriage($triage);
        });
    }

    public function history(int $hospitalId, int $episodeId, User $actor): Collection
    {
        $episode = EpisodioClinico::query()
            ->forHospital($hospitalId)
            ->with('paciente')
            ->whereKey($episodeId)
            ->firstOrFail();
        $records = Triaje::query()
            ->forHospital($hospitalId)
            ->where('episodio_clinico_id', $episodeId)
            ->with(['protocolo.niveles', 'enfermero.personal', 'signosVitales'])
            ->orderByDesc('created_at')
            ->get();

        $this->recordPatientAccess($hospitalId, $episode, $actor, $episode, 'lectura');

        return $records;
    }

    public function find(int $hospitalId, int $triageId, User $actor): Triaje
    {
        $triage = Triaje::query()
            ->forHospital($hospitalId)
            ->with(['episodio.paciente', 'protocolo.niveles', 'enfermero.personal', 'signosVitales'])
            ->whereKey($triageId)
            ->firstOrFail();
        $this->recordPatientAccess($hospitalId, $triage->episodio, $actor, $triage, 'lectura');

        return $triage;
    }

    public function priorityHistory(int $hospitalId, int $triageId, User $actor)
    {
        $triage = Triaje::query()
            ->forHospital($hospitalId)
            ->with('episodio.paciente')
            ->whereKey($triageId)
            ->firstOrFail();
        $history = AuditoriaOperacion::query()
            ->forHospital($hospitalId)
            ->where('entidad_tipo', Triaje::class)
            ->where('entidad_id', $triageId)
            ->where('accion', 'triage_priority_changed')
            ->with('actor')
            ->orderBy('ocurrido_en')
            ->get();

        $this->recordPatientAccess($hospitalId, $triage->episodio, $actor, $triage, 'lectura');

        return $history;
    }

    public function changePriority(
        int $hospitalId,
        int $triageId,
        int $priority,
        string $reason,
        User $actor,
    ): Triaje {
        return DB::transaction(function () use ($hospitalId, $triageId, $priority, $reason, $actor): Triaje {
            $triage = Triaje::query()
                ->forHospital($hospitalId)
                ->whereKey($triageId)
                ->lockForUpdate()
                ->with(['episodio.paciente', 'protocolo.niveles'])
                ->firstOrFail();
            if ($triage->estado === TriajeEstado::Cancelado) {
                throw new ClinicalWorkflowException(
                    'triage_state_conflict',
                    'No se puede cambiar la prioridad de un triaje cancelado.',
                );
            }
            $this->staff->nurse($hospitalId, $actor);
            if ((int) $triage->nivel_prioridad === $priority) {
                throw new ClinicalWorkflowException(
                    'triage_priority_unchanged',
                    'La prioridad indicada ya está asignada.',
                );
            }
            if ($triage->protocolo === null
                || ! $triage->protocolo->niveles->contains('nivel_prioridad', $priority)) {
                throw new ClinicalWorkflowException(
                    'triage_priority_not_configured',
                    'El nivel de prioridad no pertenece a la versión del protocolo usada por este triaje.',
                );
            }

            $previous = (int) $triage->nivel_prioridad;
            $triage->forceFill(['nivel_prioridad' => $priority])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'triage_priority_changed', $triage, [
                'nivel_prioridad' => $previous,
            ], [
                'nivel_prioridad' => $priority,
                'justificacion' => $reason,
                'protocolo_triaje_id' => $triage->protocolo_triaje_id,
            ]);
            $this->recordPatientAccess($hospitalId, $triage->episodio, $actor, $triage, 'actualizacion');

            return $this->loadTriage($triage);
        });
    }

    public function complete(int $hospitalId, int $triageId, User $actor): Triaje
    {
        return $this->transition($hospitalId, $triageId, TriajeEstado::Completado, null, $actor);
    }

    public function cancel(int $hospitalId, int $triageId, string $reason, User $actor): Triaje
    {
        return $this->transition($hospitalId, $triageId, TriajeEstado::Cancelado, $reason, $actor);
    }

    private function transition(
        int $hospitalId,
        int $triageId,
        TriajeEstado $next,
        ?string $reason,
        User $actor,
    ): Triaje {
        return DB::transaction(function () use ($hospitalId, $triageId, $next, $reason, $actor): Triaje {
            $triage = Triaje::query()
                ->forHospital($hospitalId)
                ->whereKey($triageId)
                ->lockForUpdate()
                ->with('episodio.paciente')
                ->firstOrFail();
            if ($triage->estado !== TriajeEstado::Pendiente) {
                throw new ClinicalWorkflowException(
                    'triage_state_transition_invalid',
                    'Solo un triaje pendiente puede completarse o cancelarse.',
                );
            }
            $this->staff->nurse($hospitalId, $actor);

            $previous = $triage->estado->value;
            $triage->forceFill([
                'estado' => $next,
                'evaluado_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'triage_state_changed', $triage, [
                'estado' => $previous,
            ], [
                'estado' => $next->value,
                'justificacion' => $reason,
            ]);
            $this->recordPatientAccess($hospitalId, $triage->episodio, $actor, $triage, 'actualizacion');

            return $this->loadTriage($triage);
        });
    }

    private function loadTriage(Triaje $triage): Triaje
    {
        return $triage->refresh()->load([
            'episodio.paciente.documentos',
            'protocolo.niveles',
            'enfermero.personal',
            'signosVitales',
        ]);
    }

    private function recordPatientAccess(
        int $hospitalId,
        EpisodioClinico $episode,
        User $actor,
        Triaje|EpisodioClinico $resource,
        string $action,
    ): void {
        $this->audit->recordPatientAccess(
            $hospitalId,
            $episode,
            $actor,
            $resource::class,
            $resource->getKey(),
            $action,
        );
    }
}
