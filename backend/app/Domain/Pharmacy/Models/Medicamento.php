<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Medicamento extends DomainModel
{
    protected $table = 'medicamentos';

    protected function casts(): array
    {
        return [
            'controlado' => 'boolean',
            'activo' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaMedicamento::class, 'categoria_medicamento_id');
    }

    public function presentaciones(): HasMany
    {
        return $this->hasMany(PresentacionMedicamento::class, 'medicamento_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('activo', true);
    }
}
