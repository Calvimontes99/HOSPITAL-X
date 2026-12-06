<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Administration\Models\Sede;
use App\Domain\Clinical\Enums\ProtocoloTriajeEstado;
use App\Domain\Clinical\Enums\SignoVitalTipo;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Models\NivelPrioridadTriaje;
use App\Domain\Clinical\Models\ProtocoloTriaje;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TriageProtocolService
{
    public function __construct(private readonly ClinicalAuditService $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $hospitalId, array $data, User $actor): ProtocoloTriaje
    {
        return DB::transaction(function () use ($hospitalId, $data, $actor): ProtocoloTriaje {
            Sede::query()->whereKey($hospitalId)->lockForUpdate()->firstOrFail();
            if (ProtocoloTriaje::query()->forHospital($hospitalId)
                ->where('codigo', $data['codigo'])
                ->where('version', $data['version'])
                ->exists()) {
                throw new ClinicalWorkflowException(
                    'triage_protocol_version_exists',
                    'Ya existe esa versión del protocolo en esta sede.',
                );
            }

            $requiredSigns = array_map(
                static fn (string $type): string => SignoVitalTipo::from($type)->value,
                $data['signos_requeridos'],
            );
            $protocol = new ProtocoloTriaje;
            $protocol->forceFill([
                'hospital_id' => $hospitalId,
                'codigo' => $data['codigo'],
                'version' => $data['version'],
                'nombre' => $data['nombre'],
                'descripcion' => $data['descripcion'] ?? null,
                'signos_requeridos' => $requiredSigns,
                'estado' => ProtocoloTriajeEstado::Borrador,
                'creado_por_user_id' => $actor->getKey(),
                'aprobado_por_user_id' => null,
                'activado_en' => null,
            ])->save();

            foreach ($data['niveles'] as $levelData) {
                $level = new NivelPrioridadTriaje;
                $level->forceFill([
                    'hospital_id' => $hospitalId,
                    'protocolo_triaje_id' => $protocol->getKey(),
                    'nivel_prioridad' => $levelData['nivel_prioridad'],
                    'codigo' => $levelData['codigo'],
                    'nombre' => $levelData['nombre'],
                    'criterios' => $levelData['criterios'],
                ])->save();
            }

            $this->audit->recordOperation($hospitalId, $actor, 'triage_protocol_created', $protocol, null, [
                'codigo' => $protocol->codigo,
                'version' => $protocol->version,
                'estado' => $protocol->estado->value,
                'niveles' => count($data['niveles']),
            ]);

            return $protocol->load('niveles');
        });
    }

    public function activate(int $hospitalId, int $protocolId, User $actor): ProtocoloTriaje
    {
        return DB::transaction(function () use ($hospitalId, $protocolId, $actor): ProtocoloTriaje {
            Sede::query()->whereKey($hospitalId)->lockForUpdate()->firstOrFail();
            $protocol = ProtocoloTriaje::query()
                ->forHospital($hospitalId)
                ->whereKey($protocolId)
                ->lockForUpdate()
                ->with('niveles')
                ->firstOrFail();

            if ($protocol->estado !== ProtocoloTriajeEstado::Borrador) {
                throw new ClinicalWorkflowException(
                    'triage_protocol_state_conflict',
                    'Solo se pueden activar protocolos en borrador.',
                );
            }

            $configuredLevels = $protocol->niveles
                ->pluck('nivel_prioridad')
                ->sort()
                ->values()
                ->all();
            if ($configuredLevels !== [1, 2, 3, 4, 5]) {
                throw new ClinicalWorkflowException(
                    'triage_protocol_levels_incomplete',
                    'El protocolo debe definir exactamente los cinco niveles existentes en el esquema.',
                );
            }

            $active = ProtocoloTriaje::query()
                ->forHospital($hospitalId)
                ->where('estado', ProtocoloTriajeEstado::Activo->value)
                ->lockForUpdate()
                ->first();

            if ($active !== null) {
                $previous = ['estado' => $active->estado->value, 'version' => $active->version];
                $active->forceFill(['estado' => ProtocoloTriajeEstado::Retirado])->save();
                $this->audit->recordOperation(
                    $hospitalId,
                    $actor,
                    'triage_protocol_retired',
                    $active,
                    $previous,
                    ['estado' => ProtocoloTriajeEstado::Retirado->value],
                );
            }

            $before = ['estado' => $protocol->estado->value];
            $protocol->forceFill([
                'estado' => ProtocoloTriajeEstado::Activo,
                'aprobado_por_user_id' => $actor->getKey(),
                'activado_en' => now(),
            ])->save();
            $this->audit->recordOperation(
                $hospitalId,
                $actor,
                'triage_protocol_activated',
                $protocol,
                $before,
                [
                    'estado' => ProtocoloTriajeEstado::Activo->value,
                    'codigo' => $protocol->codigo,
                    'version' => $protocol->version,
                ],
            );

            return $protocol->refresh()->load('niveles');
        });
    }

    public function active(int $hospitalId): ?ProtocoloTriaje
    {
        return ProtocoloTriaje::query()
            ->forHospital($hospitalId)
            ->where('estado', ProtocoloTriajeEstado::Activo->value)
            ->with('niveles')
            ->first();
    }

    public function list(int $hospitalId): Collection
    {
        return ProtocoloTriaje::query()
            ->forHospital($hospitalId)
            ->with('niveles')
            ->orderByDesc('created_at')
            ->get();
    }
}
