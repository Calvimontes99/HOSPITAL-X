<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DispensacionItem extends HospitalModel
{
    protected $table = 'dispensacion_items';

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'costo_unitario' => 'decimal:4',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function dispensacion(): BelongsTo
    {
        return $this->belongsTo(Dispensacion::class, 'dispensacion_id');
    }

    public function receta(): BelongsTo
    {
        return $this->belongsTo(Receta::class, 'receta_id');
    }

    public function recetaItem(): BelongsTo
    {
        return $this->belongsTo(RecetaItem::class, 'receta_item_id');
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(LoteMedicamento::class, 'lote_medicamento_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'dispensacion_item_id');
    }
}
