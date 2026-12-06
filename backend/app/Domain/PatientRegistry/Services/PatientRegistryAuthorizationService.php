<?php

namespace App\Domain\PatientRegistry\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class PatientRegistryAuthorizationService
{
    public function allows(User $user, int $hospitalId, string $permission): bool
    {
        $isActiveMember = DB::table('usuario_sedes')
            ->join('sedes', 'sedes.id', '=', 'usuario_sedes.hospital_id')
            ->where('usuario_sedes.user_id', $user->getKey())
            ->where('usuario_sedes.hospital_id', $hospitalId)
            ->where('usuario_sedes.estado', 'activo')
            ->where('sedes.estado', 'activa')
            ->exists();

        if (! $isActiveMember) {
            return false;
        }

        $modelType = $user->getMorphClass();

        $hasDirectPermission = DB::table('model_has_permissions as user_permissions')
            ->join('permissions', 'permissions.id', '=', 'user_permissions.permission_id')
            ->where('user_permissions.model_type', $modelType)
            ->where('user_permissions.model_id', $user->getKey())
            ->where('user_permissions.hospital_id', $hospitalId)
            ->where('permissions.name', $permission)
            ->where('permissions.guard_name', 'web')
            ->exists();

        if ($hasDirectPermission) {
            return true;
        }

        return DB::table('model_has_roles as user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.hospital_id', '=', 'user_roles.hospital_id');
            })
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('user_roles.model_type', $modelType)
            ->where('user_roles.model_id', $user->getKey())
            ->where('user_roles.hospital_id', $hospitalId)
            ->where('roles.guard_name', 'web')
            ->where('permissions.name', $permission)
            ->where('permissions.guard_name', 'web')
            ->exists();
    }
}
