<?php

namespace App\Domain\PatientRegistry\Models;

use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PacienteAlerta extends HospitalModel
{
    protected $table = 'pacientes_alertas';

    protected function casts(): array
    {
        return [
            'vigente_desde' => 'immutable_datetime',
            'vigente_hasta' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function creadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_user_id');
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('estado', 'activa')
            ->where('vigente_desde', '<=', now())
            ->where(function (Builder $valid): void {
                $valid->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>', now());
            });
    }
}
