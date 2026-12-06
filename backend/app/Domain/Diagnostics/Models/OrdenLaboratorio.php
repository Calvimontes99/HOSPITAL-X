<?php

namespace App\Domain\Diagnostics\Models;

use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Diagnostics\Enums\OrdenLaboratorioEstado;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrdenLaboratorio extends HospitalModel
{
    protected $table = 'ordenes_laboratorio';

    protected function casts(): array
    {
        return [
            'estado' => OrdenLaboratorioEstado::class,
            'ayuno_requerido' => 'boolean',
            'recibida_en' => 'immutable_datetime',
            'recolectada_en' => 'immutable_datetime',
            'resultada_en' => 'immutable_datetime',
            'verificada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function itemOrden(): BelongsTo
    {
        return $this->belongsTo(OrdenMedicaItem::class, 'orden_medica_item_id');
    }

    public function muestras(): HasMany
    {
        return $this->hasMany(MuestraLaboratorio::class, 'orden_laboratorio_id');
    }

    public function recibidaPor(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'recibida_por_personal_id');
    }

    public function resultados(): HasMany
    {
        return $this->hasMany(ResultadoLaboratorio::class, 'orden_laboratorio_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('estado', [
            OrdenLaboratorioEstado::Ordenada->value,
            OrdenLaboratorioEstado::PendienteMuestra->value,
            OrdenLaboratorioEstado::Recolectada->value,
            OrdenLaboratorioEstado::EnProceso->value,
        ]);
    }
}
