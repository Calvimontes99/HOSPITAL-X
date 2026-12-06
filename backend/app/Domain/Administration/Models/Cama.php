<?php

namespace App\Domain\Administration\Models;

use App\Domain\Emergency\Models\AsignacionCama;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cama extends HospitalModel
{
    protected $table = 'camas';

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function habitacion(): BelongsTo
    {
        return $this->belongsTo(Habitacion::class, 'habitacion_id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionCama::class, 'cama_id');
    }

    public function asignacionesActivas(): HasMany
    {
        return $this->asignaciones()->whereNull('liberada_en');
    }
}
