<?php

namespace App\Domain\Administration\Models;

use App\Domain\Admissions\Models\Cita;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Especialidad extends DomainModel
{
    protected $table = 'especialidades';

    protected function casts(): array
    {
        return ['activa' => 'boolean', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function medicos(): BelongsToMany
    {
        return $this->belongsToMany(Medico::class, 'medico_especialidades', 'especialidad_id', 'medico_id')
            ->using(MedicoEspecialidad::class)
            ->withPivot(['hospital_id', 'es_principal', 'vigente_desde', 'vigente_hasta'])
            ->withTimestamps();
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'especialidad_id');
    }

    public function horarios(): HasMany
    {
        return $this->hasMany(HorarioAtencion::class, 'especialidad_id');
    }

    public function consultas(): HasMany
    {
        return $this->hasMany(ConsultaMedica::class, 'especialidad_id');
    }
}
