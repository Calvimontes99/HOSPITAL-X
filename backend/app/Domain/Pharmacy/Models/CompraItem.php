<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompraItem extends HospitalModel
{
    protected $table = 'compra_items';

    protected function casts(): array
    {
        return [
            'cantidad_ordenada' => 'decimal:3',
            'cantidad_recibida' => 'decimal:3',
            'costo_unitario' => 'decimal:4',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class, 'compra_id');
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(PresentacionMedicamento::class, 'presentacion_medicamento_id');
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(LoteMedicamento::class, 'compra_item_id');
    }

    public function movimientosInventario(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'compra_item_id');
    }
}
