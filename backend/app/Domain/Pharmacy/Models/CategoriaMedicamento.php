<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoriaMedicamento extends DomainModel
{
    protected $table = 'categorias_medicamentos';

    protected function casts(): array
    {
        return [
            'activa' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function medicamentos(): HasMany
    {
        return $this->hasMany(Medicamento::class, 'categoria_medicamento_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('activa', true);
    }
}
