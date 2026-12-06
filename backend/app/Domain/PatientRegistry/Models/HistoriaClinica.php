<?php

namespace App\Domain\PatientRegistry\Models;

use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HistoriaClinica extends DomainModel
{
    protected $table = 'historias_clinicas';

    protected function casts(): array
    {
        return [
            'abierta_en' => 'immutable_datetime',
            'cerrada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function antecedentes(): HasMany
    {
        return $this->hasMany(AntecedenteMedico::class, 'historia_clinica_id');
    }

    public function alergias(): HasMany
    {
        return $this->hasMany(Alergia::class, 'historia_clinica_id');
    }

    public function enfermedadesCronicas(): HasMany
    {
        return $this->hasMany(EnfermedadCronica::class, 'historia_clinica_id');
    }
}
