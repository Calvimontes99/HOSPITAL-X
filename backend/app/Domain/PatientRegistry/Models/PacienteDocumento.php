<?php

namespace App\Domain\PatientRegistry\Models;

use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PacienteDocumento extends DomainModel
{
    protected $table = 'pacientes_documentos';

    protected $hidden = [
        'numero_documento',
        'complemento',
        'numero_normalizado',
        'complemento_normalizado',
    ];

    protected function casts(): array
    {
        return [
            'es_principal' => 'boolean',
            'activo' => 'boolean',
            'verificado_en' => 'immutable_datetime',
            'vigente_hasta' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('activo', true);
    }
}
