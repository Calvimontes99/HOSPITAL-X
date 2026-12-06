<?php

namespace App\Domain\Finance\Models;

use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Diagnostics\Models\CatalogoEstudio;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServicioTarifa extends HospitalModel
{
    protected $table = 'servicios_tarifas';

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'vigente_desde' => 'immutable_date',
            'vigente_hasta' => 'immutable_date',
            'activa' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_hospitalario_id');
    }

    public function estudio(): BelongsTo
    {
        return $this->belongsTo(CatalogoEstudio::class, 'estudio_id');
    }

    public function itemsFactura(): HasMany
    {
        return $this->hasMany(FacturaItem::class, 'servicio_tarifa_id');
    }
}
