<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfiguracionTurno extends HospitalModel
{
    protected $table = 'configuraciones_turnos';

    protected function casts(): array
    {
        return [
            'siguiente_numero' => 'integer',
            'ultima_fecha' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function cola(): BelongsTo
    {
        return $this->belongsTo(ColaAtencion::class, 'cola_atencion_id');
    }
}
