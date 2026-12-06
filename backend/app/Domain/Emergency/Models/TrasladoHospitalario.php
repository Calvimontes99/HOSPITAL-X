<?php

namespace App\Domain\Emergency\Models;

use App\Domain\Administration\Models\Cama;
use App\Domain\Emergency\Enums\TrasladoHospitalarioEstado;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrasladoHospitalario extends HospitalModel
{
    protected $table = 'traslados_hospitalarios';

    protected function casts(): array
    {
        return [
            'estado' => TrasladoHospitalarioEstado::class,
            'solicitado_en' => 'immutable_datetime',
            'aceptado_en' => 'immutable_datetime',
            'completado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function hospitalizacion(): BelongsTo
    {
        return $this->belongsTo(Hospitalizacion::class, 'hospitalizacion_id');
    }

    public function asignacionOrigen(): BelongsTo
    {
        return $this->belongsTo(AsignacionCama::class, 'asignacion_origen_id');
    }

    public function camaDestino(): BelongsTo
    {
        return $this->belongsTo(Cama::class, 'cama_destino_id');
    }

    public function solicitadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitado_por_user_id');
    }

    public function aceptadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aceptado_por_user_id');
    }
}
