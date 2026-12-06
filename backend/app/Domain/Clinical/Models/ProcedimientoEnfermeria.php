<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Administration\Models\Enfermero;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcedimientoEnfermeria extends HospitalModel
{
    protected $table = 'procedimientos_enfermeria';

    protected function casts(): array
    {
        return [
            'realizado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function registro(): BelongsTo
    {
        return $this->belongsTo(RegistroEnfermeria::class, 'registro_enfermeria_id');
    }

    public function realizadoPor(): BelongsTo
    {
        return $this->belongsTo(Enfermero::class, 'realizado_por_enfermero_id');
    }
}
