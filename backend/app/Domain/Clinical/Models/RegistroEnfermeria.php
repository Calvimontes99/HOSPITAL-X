<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Administration\Models\Enfermero;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Pharmacy\Models\AdministracionMedicamento;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RegistroEnfermeria extends HospitalModel
{
    protected $table = 'registros_enfermeria';

    protected function casts(): array
    {
        return [
            'registrado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function enfermero(): BelongsTo
    {
        return $this->belongsTo(Enfermero::class, 'enfermero_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }

    public function valoracion(): HasOne
    {
        return $this->hasOne(ValoracionEnfermeria::class, 'registro_enfermeria_id');
    }

    public function procedimientos(): HasMany
    {
        return $this->hasMany(ProcedimientoEnfermeria::class, 'registro_enfermeria_id');
    }

    public function balancesHidricos(): HasMany
    {
        return $this->hasMany(BalanceHidrico::class, 'registro_enfermeria_id');
    }

    public function administracionesMedicamentos(): HasMany
    {
        return $this->hasMany(AdministracionMedicamento::class, 'registro_enfermeria_id');
    }
}
