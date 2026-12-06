<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Pharmacy\Enums\DispensacionEstado;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispensacion extends HospitalModel
{
    protected $table = 'dispensaciones';

    protected function casts(): array
    {
        return [
            'estado' => DispensacionEstado::class,
            'dispensada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function receta(): BelongsTo
    {
        return $this->belongsTo(Receta::class, 'receta_id');
    }

    public function dispensadaPor(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'dispensado_por_personal_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DispensacionItem::class, 'dispensacion_id');
    }
}
