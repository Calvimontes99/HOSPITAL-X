<?php

namespace App\Domain\Administration\Models;

use App\Domain\Shared\Models\DomainPivot;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicoEspecialidad extends DomainPivot
{
    protected $table = 'medico_especialidades';

    protected function casts(): array
    {
        return [
            'es_principal' => 'boolean',
            'vigente_desde' => 'immutable_date',
            'vigente_hasta' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function medico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'medico_id');
    }

    public function especialidad(): BelongsTo
    {
        return $this->belongsTo(Especialidad::class, 'especialidad_id');
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'hospital_id');
    }
}
