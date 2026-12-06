<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MovimientoInventario extends HospitalModel
{
    protected $table = 'movimientos_inventario';

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'costo_unitario' => 'decimal:4',
            'movido_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(LoteMedicamento::class, 'lote_medicamento_id');
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(PresentacionMedicamento::class, 'presentacion_medicamento_id');
    }

    public function compraItem(): BelongsTo
    {
        return $this->belongsTo(CompraItem::class, 'compra_item_id');
    }

    public function dispensacionItem(): BelongsTo
    {
        return $this->belongsTo(DispensacionItem::class, 'dispensacion_item_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }
}
