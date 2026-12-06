<?php

namespace App\Domain\Administration\Models;

use App\Domain\Clinical\Models\PlanCuidados;
use App\Domain\Clinical\Models\ProcedimientoEnfermeria;
use App\Domain\Clinical\Models\RegistroEnfermeria;
use App\Domain\Clinical\Models\Triaje;
use App\Domain\Pharmacy\Models\AdministracionMedicamento;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enfermero extends HospitalModel
{
    protected $table = 'enfermeros';

    public function personal(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'personal_hospitalario_id');
    }

    public function triajes(): HasMany
    {
        return $this->hasMany(Triaje::class, 'enfermero_id');
    }

    public function registros(): HasMany
    {
        return $this->hasMany(RegistroEnfermeria::class, 'enfermero_id');
    }

    public function planesCuidados(): HasMany
    {
        return $this->hasMany(PlanCuidados::class, 'responsable_enfermero_id');
    }

    public function procedimientos(): HasMany
    {
        return $this->hasMany(ProcedimientoEnfermeria::class, 'realizado_por_enfermero_id');
    }

    public function administracionesMedicamentos(): HasMany
    {
        return $this->hasMany(AdministracionMedicamento::class, 'administrado_por_enfermero_id');
    }
}
