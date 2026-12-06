<?php

namespace App\Domain\PatientRegistry\Models;

use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PacienteResponsable extends DomainModel
{
    protected $table = 'pacientes_responsables';

    protected function casts(): array
    {
        return [
            'responsable_legal' => 'boolean',
            'vigente_desde' => 'immutable_date',
            'vigente_hasta' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function pacienteRelacionado(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_relacionado_id');
    }
}
