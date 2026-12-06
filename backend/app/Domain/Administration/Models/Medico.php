<?php

namespace App\Domain\Administration\Models;

use App\Domain\Admissions\Models\Cita;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Clinical\Models\Tratamiento;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Emergency\Models\AltaHospitalaria;
use App\Domain\Emergency\Models\EmergenciaEvaluacion;
use App\Domain\Pharmacy\Models\Receta;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Medico extends HospitalModel
{
    protected $table = 'medicos';

    public function personal(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'personal_hospitalario_id');
    }

    public function especialidades(): BelongsToMany
    {
        return $this->belongsToMany(Especialidad::class, 'medico_especialidades', 'medico_id', 'especialidad_id')
            ->using(MedicoEspecialidad::class)
            ->withPivot(['hospital_id', 'es_principal', 'vigente_desde', 'vigente_hasta'])
            ->withTimestamps();
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'medico_id');
    }

    public function horarios(): HasMany
    {
        return $this->hasMany(HorarioAtencion::class, 'medico_id');
    }

    public function consultas(): HasMany
    {
        return $this->hasMany(ConsultaMedica::class, 'medico_id');
    }

    public function tratamientosIndicados(): HasMany
    {
        return $this->hasMany(Tratamiento::class, 'indicado_por_medico_id');
    }

    public function ordenes(): HasMany
    {
        return $this->hasMany(OrdenMedica::class, 'medico_ordenante_id');
    }

    public function recetas(): HasMany
    {
        return $this->hasMany(Receta::class, 'medico_prescriptor_id');
    }

    public function evaluacionesEmergencia(): HasMany
    {
        return $this->hasMany(EmergenciaEvaluacion::class, 'evaluado_por_medico_id');
    }

    public function altas(): HasMany
    {
        return $this->hasMany(AltaHospitalaria::class, 'responsable_medico_id');
    }

    public function asignacionesConsultorio(): HasMany
    {
        return $this->hasMany(AsignacionConsultorio::class, 'medico_id');
    }
}
