<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Turno extends HospitalModel
{
    protected $table = 'turnos';

    protected function casts(): array
    {
        return [
            'numero_intento' => 'integer',
            'fecha' => 'immutable_date',
            'numero' => 'integer',
            'prioridad' => 'integer',
            'ingresado_en' => 'immutable_datetime',
            'iniciado_en' => 'immutable_datetime',
            'finalizado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function ficha(): BelongsTo
    {
        return $this->belongsTo(Ficha::class, 'ficha_id');
    }

    public function cola(): BelongsTo
    {
        return $this->belongsTo(ColaAtencion::class, 'cola_atencion_id');
    }

    public function estadoAtencion(): BelongsTo
    {
        return $this->belongsTo(EstadoAtencion::class, 'estado_atencion_id');
    }

    public function llamados(): HasMany
    {
        return $this->hasMany(TurnoLlamado::class, 'turno_id')->orderBy('secuencia');
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereHas('estadoAtencion', fn (Builder $state) => $state->where('codigo', 'waiting'));
    }
}
