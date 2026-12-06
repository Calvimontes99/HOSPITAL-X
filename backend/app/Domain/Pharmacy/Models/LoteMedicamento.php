<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Enums\LoteMedicamentoEstado;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoteMedicamento extends HospitalModel
{
    protected $table = 'lotes_medicamentos';

    protected function casts(): array
    {
        return [
            'estado' => LoteMedicamentoEstado::class,
            'fecha_vencimiento' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(PresentacionMedicamento::class, 'presentacion_medicamento_id');
    }

    public function compraItem(): BelongsTo
    {
        return $this->belongsTo(CompraItem::class, 'compra_item_id');
    }

    public function itemsDispensados(): HasMany
    {
        return $this->hasMany(DispensacionItem::class, 'lote_medicamento_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'lote_medicamento_id');
    }

    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('estado', 'disponible')
            ->whereDate('fecha_vencimiento', '>=', today());
    }
}
