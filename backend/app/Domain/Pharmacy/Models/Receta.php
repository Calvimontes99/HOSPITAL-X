<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Pharmacy\Enums\RecetaEstado;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receta extends HospitalModel
{
    protected $table = 'recetas';

    protected $hidden = ['indicaciones_generales'];

    protected function casts(): array
    {
        return [
            'estado' => RecetaEstado::class,
            'emitida_en' => 'immutable_datetime',
            'firmada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function consulta(): BelongsTo
    {
        return $this->belongsTo(ConsultaMedica::class, 'consulta_medica_id');
    }

    public function medicoPrescriptor(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'medico_prescriptor_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecetaItem::class, 'receta_id');
    }

    public function dispensaciones(): HasMany
    {
        return $this->hasMany(Dispensacion::class, 'receta_id');
    }
}
