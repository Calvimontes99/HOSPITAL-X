<?php

namespace App\Domain\Administration\Models;

use App\Domain\Shared\Models\DomainModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permiso extends DomainModel
{
    protected $table = 'permissions';

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'role_has_permissions', 'permission_id', 'role_id');
    }

    public function usuarios(): BelongsToMany
    {
        return $this->morphedByMany(User::class, 'model', 'model_has_permissions', 'permission_id', 'model_id')
            ->withPivot('hospital_id');
    }
}
