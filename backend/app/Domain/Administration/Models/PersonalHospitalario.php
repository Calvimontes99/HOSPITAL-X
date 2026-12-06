<?php

namespace App\Domain\Administration\Models;

use App\Domain\Diagnostics\Models\MuestraLaboratorio;
use App\Domain\Pharmacy\Models\Dispensacion;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PersonalHospitalario extends HospitalModel
{
    protected $table = 'personal_hospitalario';

    protected function casts(): array
    {
        return [
            'fecha_contratacion' => 'immutable_date',
            'fecha_baja' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_id');
    }

    public function medico(): HasOne
    {
        return $this->hasOne(Medico::class, 'personal_hospitalario_id');
    }

    public function enfermero(): HasOne
    {
        return $this->hasOne(Enfermero::class, 'personal_hospitalario_id');
    }

    public function muestrasRecolectadas(): HasMany
    {
        return $this->hasMany(MuestraLaboratorio::class, 'recolectada_por_personal_id');
    }

    public function dispensaciones(): HasMany
    {
        return $this->hasMany(Dispensacion::class, 'dispensado_por_personal_id');
    }
}
