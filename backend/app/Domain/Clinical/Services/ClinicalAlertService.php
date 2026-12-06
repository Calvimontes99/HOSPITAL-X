<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Admissions\Enums\EpisodioEstado;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Enums\TriajeEstado;
use App\Domain\Clinical\Models\Triaje;
use App\Domain\Emergency\Enums\EmergenciaEstado;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Models\User;

class ClinicalAlertService
{
    public function __construct(private readonly ClinicalAuditService $audit) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function forHospital(int $hospitalId, User $actor, ?int $episodeId = null): array
    {
        $query = EpisodioClinico::query()
            ->forHospital($hospitalId)
            ->with([
                'paciente',
                'emergencia',
                'triajes.protocolo',
                'triajes.signosVitales',
                'planesCuidados.items',
            ]);

        if ($episodeId !== null) {
            $query->whereKey($episodeId);
        } else {
            $query->where('estado', EpisodioEstado::Abierto->value)
                ->where(function ($builder): void {
                    $builder->whereHas('emergencia', fn ($emergency) => $emergency
                        ->whereNotIn('estado', [EmergenciaEstado::Alta->value, EmergenciaEstado::Transferido->value]))
                        ->orWhereHas('triajes', fn ($triage) => $triage
                            ->where('estado', TriajeEstado::Pendiente->value))
                        ->orWhereHas('planesCuidados.items', fn ($item) => $item->where('estado', 'pendiente'));
                })
                ->orderBy('id')
                ->limit(100);
        }

        $episodes = $query->get();
        $alerts = [];
        foreach ($episodes as $episode) {
            $episodeAlerts = $this->forEpisode($episode);
            $alerts = [...$alerts, ...$episodeAlerts];

            $this->audit->recordPatientAccess(
                $hospitalId,
                $episode,
                $actor,
                EpisodioClinico::class,
                (int) $episode->getKey(),
                'lectura',
            );
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_alerts_viewed', $episode, null, [
                'alert_codes' => array_column($episodeAlerts, 'codigo'),
            ]);
        }

        return $alerts;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function forEpisode(EpisodioClinico $episode): array
    {
        $alerts = [];
        $emergency = $episode->emergencia;
        $triages = $episode->triajes->sortByDesc('created_at')->values();
        $activeTriage = $triages->first(fn (Triaje $triage): bool => $triage->estado !== TriajeEstado::Cancelado);

        if ($emergency !== null
            && $emergency->estado === EmergenciaEstado::Registrado
            && $activeTriage === null) {
            $alerts[] = $this->alert(
                $episode,
                $emergency,
                'triaje_pendiente',
                ['registro' => 'triaje'],
            );
        }

        if ($activeTriage !== null) {
            if ($activeTriage->estado === TriajeEstado::Pendiente) {
                $alerts[] = $this->alert(
                    $episode,
                    $emergency,
                    'evaluacion_triaje_pendiente',
                    ['triaje_id' => $activeTriage->getKey()],
                );
            }

            $required = $activeTriage->protocolo?->signos_requeridos ?? [];
            $recorded = $activeTriage->signosVitales->pluck('tipo')->unique()->all();
            $missing = array_values(array_diff($required, $recorded));
            if ($missing !== []) {
                $alerts[] = $this->alert(
                    $episode,
                    $emergency,
                    'signos_vitales_incompletos',
                    [
                        'triaje_id' => $activeTriage->getKey(),
                        'tipos_faltantes' => $missing,
                    ],
                );
            }
        }

        foreach ($episode->planesCuidados as $plan) {
            $pendingCount = $plan->items->where('estado', 'pendiente')->count();
            if ($pendingCount > 0) {
                $alerts[] = $this->alert(
                    $episode,
                    $emergency,
                    'actividades_enfermeria_pendientes',
                    [
                        'plan_cuidados_id' => $plan->getKey(),
                        'cantidad' => $pendingCount,
                    ],
                );
            }
        }

        return $alerts;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function alert(
        EpisodioClinico $episode,
        ?EmergenciaIngreso $emergency,
        string $code,
        array $details,
    ): array {
        return [
            'episodio_id' => $episode->getKey(),
            'emergencia_ingreso_id' => $emergency?->getKey(),
            'codigo' => $code,
            'nivel' => 'informativa',
            'detalles' => $details,
        ];
    }
}
