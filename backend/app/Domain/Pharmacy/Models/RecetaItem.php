<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecetaItem extends HospitalModel
{
    protected $table = 'receta_items';

    protected function casts(): array
    {
        return [
            'dosis' => 'decimal:4',
            'duracion_dias' => 'integer',
            'cantidad_prescrita' => 'decimal:3',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function receta(): BelongsTo
    {
        return $this->belongsTo(Receta::class, 'receta_id');
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(PresentacionMedicamento::class, 'presentacion_medicamento_id');
    }

    public function dispensaciones(): HasMany
    {
        return $this->hasMany(DispensacionItem::class, 'receta_item_id');
    }

    public function administraciones(): HasMany
    {
        return $this->hasMany(AdministracionMedicamento::class, 'receta_item_id');
    }
}
