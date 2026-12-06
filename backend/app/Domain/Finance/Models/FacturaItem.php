<?php

namespace App\Domain\Finance\Models;

use App\Domain\Diagnostics\Models\OrdenMedicaItem;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacturaItem extends HospitalModel
{
    protected $table = 'factura_items';

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'precio_unitario' => 'decimal:2',
            'descuento' => 'decimal:2',
            'impuesto' => 'decimal:2',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class, 'factura_id');
    }

    public function tarifa(): BelongsTo
    {
        return $this->belongsTo(ServicioTarifa::class, 'servicio_tarifa_id');
    }

    public function itemOrdenMedica(): BelongsTo
    {
        return $this->belongsTo(OrdenMedicaItem::class, 'orden_medica_item_id');
    }
}
