<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignoVital extends HospitalModel
{
    protected $table = 'signos_vitales';

    protected function casts(): array
    {
        return [
            'valor' => 'decimal:4',
            'medido_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function triaje(): BelongsTo
    {
        return $this->belongsTo(Triaje::class, 'triaje_id');
    }

    public function valoracionEnfermeria(): BelongsTo
    {
        return $this->belongsTo(ValoracionEnfermeria::class, 'valoracion_enfermeria_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }
}
