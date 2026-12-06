<?php

namespace App\Domain\Administration\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Departamento extends HospitalModel
{
    protected $table = 'departamentos';

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function servicios(): HasMany
    {
        return $this->hasMany(ServicioHospitalario::class, 'departamento_id');
    }

    public function consultorios(): HasMany
    {
        return $this->hasMany(Consultorio::class, 'departamento_id');
    }

    public function habitaciones(): HasMany
    {
        return $this->hasMany(Habitacion::class, 'departamento_id');
    }

    public function personal(): HasMany
    {
        return $this->hasMany(PersonalHospitalario::class, 'departamento_id');
    }
}
