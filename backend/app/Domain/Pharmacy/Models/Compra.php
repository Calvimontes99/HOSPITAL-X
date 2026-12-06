<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Enums\CompraEstado;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Compra extends HospitalModel
{
    protected $table = 'compras';

    protected function casts(): array
    {
        return [
            'estado' => CompraEstado::class,
            'fecha_orden' => 'immutable_date',
            'fecha_esperada' => 'immutable_date',
            'fecha_recepcion' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function solicitadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitado_por_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CompraItem::class, 'compra_id');
    }
}
