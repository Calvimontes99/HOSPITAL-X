<?php

namespace App\Domain\Administration\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Consultorio extends HospitalModel
{
    protected $table = 'consultorios';

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_id');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_hospitalario_id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionConsultorio::class, 'consultorio_id');
    }
}
