<?php

namespace App\Domain\Diagnostics\Models;

use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Diagnostics\Enums\MuestraLaboratorioEstado;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MuestraLaboratorio extends HospitalModel
{
    protected $table = 'muestras_laboratorio';

    protected function casts(): array
    {
        return [
            'estado' => MuestraLaboratorioEstado::class,
            'recolectada_en' => 'immutable_datetime',
            'recibida_en' => 'immutable_datetime',
            'rechazada_en' => 'immutable_datetime',
            'procesada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function ordenLaboratorio(): BelongsTo
    {
        return $this->belongsTo(OrdenLaboratorio::class, 'orden_laboratorio_id');
    }

    public function recolectadaPor(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'recolectada_por_personal_id');
    }

    public function recibidaPor(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'recibida_por_personal_id');
    }

    public function rechazadaPor(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'rechazada_por_personal_id');
    }

    public function procesadaPor(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'procesada_por_personal_id');
    }

    public function resultados(): HasMany
    {
        return $this->hasMany(ResultadoLaboratorio::class, 'muestra_id');
    }
}
