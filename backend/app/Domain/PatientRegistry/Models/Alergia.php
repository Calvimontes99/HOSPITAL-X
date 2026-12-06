<?php

namespace App\Domain\PatientRegistry\Models;

use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alergia extends HospitalModel
{
    protected $table = 'alergias';

    protected function casts(): array
    {
        return [
            'verificada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function historiaClinica(): BelongsTo
    {
        return $this->belongsTo(HistoriaClinica::class, 'historia_clinica_id');
    }

    public function registradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }
}
