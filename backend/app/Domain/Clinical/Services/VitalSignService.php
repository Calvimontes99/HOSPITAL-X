<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Admissions\Enums\EpisodioEstado;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Enums\TriajeEstado;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Models\SignoVital;
use App\Domain\Clinical\Models\Triaje;
use App\Domain\Clinical\Models\ValoracionEnfermeria;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class VitalSignService
{
    public function __construct(
        private readonly ClinicalAuditService $audit,
        private readonly ClinicalStaffResolver $staff,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function record(
        int $hospitalId,
        int $episodeId,
        array $data,
        string $idempotencyKey,
        User $actor,
    ): SignoVital {
        return DB::transaction(function () use ($hospitalId, $episodeId, $data, $idempotencyKey, $actor): SignoVital {
            $episode = EpisodioClinico::query()
                ->forHospital($hospitalId)
                ->whereKey($episodeId)
                ->lockForUpdate()
                ->with('paciente')
                ->firstOrFail();
            if ($episode->estado !== EpisodioEstado::Abierto) {
                throw new ClinicalWorkflowException(
                    'vital_sign_episode_not_open',
                    'Solo se pueden registrar signos vitales en un episodio abierto.',
                );
            }

            $nurse = $this->staff->nurse($hospitalId, $actor);
            $originType = $data['origen_tipo'];
            $triageId = null;
            $assessmentId = null;
            if ($originType === 'triaje') {
                $triage = Triaje::query()
                    ->forHospital($hospitalId)
                    ->whereKey($data['origen_id'])
                    ->where('episodio_clinico_id', $episodeId)
                    ->firstOrFail();
                if ($triage->estado === TriajeEstado::Cancelado) {
                    throw new ClinicalWorkflowException(
                        'vital_sign_triage_cancelled',
                        'No se pueden agregar signos vitales a un triaje cancelado.',
                    );
                }
                $triageId = (int) $triage->getKey();
            } else {
                $assessment = ValoracionEnfermeria::query()
                    ->forHospital($hospitalId)
                    ->whereKey($data['origen_id'])
                    ->whereHas('registro', fn ($query) => $query->where('episodio_clinico_id', $episodeId))
                    ->firstOrFail();
                $assessmentId = (int) $assessment->getKey();
            }

            $fingerprint = ClinicalRequestFingerprint::make([
                'episodio_clinico_id' => $episodeId,
                'data' => $data,
            ]);
            $existing = SignoVital::query()
                ->forHospital($hospitalId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->idempotency_hash, $fingerprint)) {
                    throw new ClinicalWorkflowException(
                        'vital_sign_idempotency_key_reused',
                        'La clave de idempotencia ya se utilizó con datos distintos.',
                    );
                }

                $this->recordPatientAccess($hospitalId, $episode, $actor, $existing, 'lectura');

                return $existing;
            }

            $vital = new SignoVital;
            $vital->forceFill([
                'hospital_id' => $hospitalId,
                'triaje_id' => $triageId,
                'valoracion_enfermeria_id' => $assessmentId,
                'registrado_por_user_id' => $actor->getKey(),
                'tipo' => $data['tipo'],
                'valor' => $data['valor'],
                'unidad' => $data['unidad'],
                'medido_en' => isset($data['medido_en']) ? CarbonImmutable::parse($data['medido_en']) : now(),
                'idempotency_key' => $idempotencyKey,
                'idempotency_hash' => $fingerprint,
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'vital_sign_recorded', $vital, null, [
                'episodio_clinico_id' => $episodeId,
                'tipo' => $vital->tipo,
                'origen_tipo' => $originType,
                'origen_id' => $data['origen_id'],
            ]);
            $this->recordPatientAccess($hospitalId, $episode, $actor, $vital, 'creacion');

            return $this->load($vital);
        });
    }

    public function forEpisode(int $hospitalId, int $episodeId, User $actor): LengthAwarePaginator
    {
        $episode = EpisodioClinico::query()
            ->forHospital($hospitalId)
            ->with('paciente')
            ->whereKey($episodeId)
            ->firstOrFail();
        $vitals = SignoVital::query()
            ->forHospital($hospitalId)
            ->where(function ($query) use ($episodeId): void {
                $query->whereHas('triaje', fn ($triage) => $triage->where('episodio_clinico_id', $episodeId))
                    ->orWhereHas('valoracionEnfermeria.registro', fn ($record) => $record
                        ->where('episodio_clinico_id', $episodeId));
            })
            ->with(['triaje', 'valoracionEnfermeria.registro'])
            ->orderByDesc('medido_en')
            ->paginate(100);
        $this->recordPatientAccess($hospitalId, $episode, $actor, $episode, 'lectura');

        return $vitals;
    }

    private function load(SignoVital $vital): SignoVital
    {
        return $vital->refresh()->load(['triaje', 'valoracionEnfermeria.registro']);
    }

    private function recordPatientAccess(
        int $hospitalId,
        EpisodioClinico $episode,
        User $actor,
        SignoVital|EpisodioClinico $resource,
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
