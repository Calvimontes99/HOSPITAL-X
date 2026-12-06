<?php

namespace App\Domain\Emergency\Models;

use App\Domain\Administration\Models\Cama;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsignacionCama extends HospitalModel
{
    protected $table = 'asignaciones_camas';

    protected function casts(): array
    {
        return [
            'asignada_en' => 'immutable_datetime',
            'liberada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function hospitalizacion(): BelongsTo
    {
        return $this->belongsTo(Hospitalizacion::class, 'hospitalizacion_id');
    }

    public function cama(): BelongsTo
    {
        return $this->belongsTo(Cama::class, 'cama_id');
    }

    public function asignadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asignada_por_user_id');
    }

    public function liberadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'liberada_por_user_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('liberada_en');
    }
}
