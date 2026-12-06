<?php

namespace App\Domain\PatientRegistry\Models;

use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnfermedadCronica extends HospitalModel
{
    protected $table = 'enfermedades_cronicas';

    protected function casts(): array
    {
        return [
            'diagnosticada_en' => 'immutable_date',
            'resuelta_en' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function historiaClinica(): BelongsTo
    {
        return $this->belongsTo(HistoriaClinica::class, 'historia_clinica_id');
    }

    public function diagnostico(): BelongsTo
    {
        return $this->belongsTo(CatalogoDiagnostico::class, 'diagnostico_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }
}
