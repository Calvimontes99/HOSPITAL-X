<?php

namespace App\Domain\Diagnostics\Models;

use App\Domain\Finance\Models\FacturaItem;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrdenMedicaItem extends HospitalModel
{
    protected $table = 'ordenes_medicas_items';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenMedica::class, 'orden_medica_id');
    }

    public function estudio(): BelongsTo
    {
        return $this->belongsTo(CatalogoEstudio::class, 'estudio_id');
    }

    public function ordenLaboratorio(): HasOne
    {
        return $this->hasOne(OrdenLaboratorio::class, 'orden_medica_item_id');
    }

    public function ordenImagen(): HasOne
    {
        return $this->hasOne(OrdenImagen::class, 'orden_medica_item_id');
    }

    public function itemsFactura(): HasMany
    {
        return $this->hasMany(FacturaItem::class, 'orden_medica_item_id');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(ArchivoMedico::class, 'orden_medica_item_id');
    }
}
