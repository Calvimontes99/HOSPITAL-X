<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Clinical\Enums\ProtocoloTriajeEstado;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProtocoloTriaje extends HospitalModel
{
    protected $table = 'protocolos_triaje';

    protected function casts(): array
    {
        return [
            'signos_requeridos' => 'array',
            'estado' => ProtocoloTriajeEstado::class,
            'activado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function niveles(): HasMany
    {
        return $this->hasMany(NivelPrioridadTriaje::class, 'protocolo_triaje_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_user_id');
    }

    public function aprobadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por_user_id');
    }

    public function triajes(): HasMany
    {
        return $this->hasMany(Triaje::class, 'protocolo_triaje_id');
    }
}
