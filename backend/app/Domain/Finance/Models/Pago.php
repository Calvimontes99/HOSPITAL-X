<?php

namespace App\Domain\Finance\Models;

use App\Domain\Finance\Enums\PagoEstado;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pago extends HospitalModel
{
    protected $table = 'pagos';

    protected function casts(): array
    {
        return [
            'estado' => PagoEstado::class,
            'monto' => 'decimal:2',
            'confirmado_en' => 'immutable_datetime',
            'reembolsado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class, 'factura_id');
    }

    public function recibidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recibido_por_user_id');
    }

    public function movimientoCaja(): HasOne
    {
        return $this->hasOne(MovimientoCaja::class, 'pago_id');
    }
}
