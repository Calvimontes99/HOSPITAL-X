<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Audit\Models\AccesoHistorialLog;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ClinicalAuditService
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function recordOperation(
        int $hospitalId,
        User $actor,
        string $action,
        Model $entity,
        ?array $before = null,
        ?array $after = null,
    ): void {
        $audit = new AuditoriaOperacion;
        $audit->forceFill([
            'hospital_id' => $hospitalId,
            'actor_user_id' => $actor->getKey(),
            'accion' => $action,
            'entidad_tipo' => $entity::class,
            'entidad_id' => $entity->getKey(),
            'estado_anterior' => $before,
            'estado_nuevo' => $after,
            'correlation_id' => (string) Str::uuid(),
            'ip_address' => null,
            'user_agent' => null,
            'ocurrido_en' => now(),
        ])->save();
    }

    public function recordPatientAccess(
        int $hospitalId,
        EpisodioClinico $episode,
        User $actor,
        string $resourceType,
        ?int $resourceId,
        string $action,
        ?string $reason = null,
    ): void {
        $episode->loadMissing('paciente');

        $log = new AccesoHistorialLog;
        $log->forceFill([
            'hospital_id' => $hospitalId,
            'paciente_id' => $episode->paciente_id,
            'user_id' => $actor->getKey(),
            'recurso_tipo' => $resourceType,
            'recurso_id' => $resourceId,
            'accion' => $action,
            'motivo' => $reason,
            'ip_address' => null,
            'accedido_en' => now(),
        ])->save();
    }
}
