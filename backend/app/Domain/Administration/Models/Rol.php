<?php

namespace App\Domain\Administration\Models;

use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Rol extends HospitalModel
{
    protected $table = 'roles';

    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'role_has_permissions', 'role_id', 'permission_id');
    }

    public function usuarios(): BelongsToMany
    {
        return $this->morphedByMany(User::class, 'model', 'model_has_roles', 'role_id', 'model_id')
            ->withPivot('hospital_id');
    }
}
