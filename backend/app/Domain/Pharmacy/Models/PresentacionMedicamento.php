<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PresentacionMedicamento extends DomainModel
{
    protected $table = 'presentaciones_medicamentos';

    protected function casts(): array
    {
        return [
            'activa' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function medicamento(): BelongsTo
    {
        return $this->belongsTo(Medicamento::class, 'medicamento_id');
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(LoteMedicamento::class, 'presentacion_medicamento_id');
    }

    public function itemsReceta(): HasMany
    {
        return $this->hasMany(RecetaItem::class, 'presentacion_medicamento_id');
    }

    public function itemsCompra(): HasMany
    {
        return $this->hasMany(CompraItem::class, 'presentacion_medicamento_id');
    }
}
