<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NivelPrioridadTriaje extends HospitalModel
{
    protected $table = 'niveles_prioridad_triaje';

    protected function casts(): array
    {
        return [
            'nivel_prioridad' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function protocolo(): BelongsTo
    {
        return $this->belongsTo(ProtocoloTriaje::class, 'protocolo_triaje_id');
    }
}
