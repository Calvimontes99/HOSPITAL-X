<?php

namespace App\Domain\Diagnostics\Models;

use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Diagnostics\Enums\OrdenImagenEstado;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrdenImagen extends HospitalModel
{
    protected $table = 'ordenes_imagen';

    protected function casts(): array
    {
        return [
            'estado' => OrdenImagenEstado::class,
            'recibida_en' => 'immutable_datetime',
            'programada_en' => 'immutable_datetime',
            'realizada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function itemOrden(): BelongsTo
    {
        return $this->belongsTo(OrdenMedicaItem::class, 'orden_medica_item_id');
    }

    public function completadaPor(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'completada_por_personal_id');
    }

    public function resultado(): HasOne
    {
        return $this->hasOne(ResultadoImagen::class, 'orden_imagen_id')->orderByDesc('version');
    }

    public function resultados(): HasMany
    {
        return $this->hasMany(ResultadoImagen::class, 'orden_imagen_id')->orderBy('version');
    }
}
