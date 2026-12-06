<?php

namespace App\Domain\Diagnostics\Models;

use App\Domain\Finance\Models\ServicioTarifa;
use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogoEstudio extends DomainModel
{
    protected $table = 'catalogo_estudios';

    protected function casts(): array
    {
        return [
            'requiere_ayuno' => 'boolean',
            'activo' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function itemsOrdenados(): HasMany
    {
        return $this->hasMany(OrdenMedicaItem::class, 'estudio_id');
    }

    public function tarifas(): HasMany
    {
        return $this->hasMany(ServicioTarifa::class, 'estudio_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('activo', true);
    }
}
