<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvolucionMedica extends HospitalModel
{
    protected $table = 'evoluciones_medicas';

    protected $hidden = [
        'contenido',
        'soap_subjetivo',
        'soap_objetivo',
        'soap_evaluacion',
        'soap_plan',
        'motivo_enmienda',
    ];

    protected function casts(): array
    {
        return [
            'firmada_en' => 'immutable_datetime',
            'registrada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function consulta(): BelongsTo
    {
        return $this->belongsTo(ConsultaMedica::class, 'consulta_medica_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_user_id');
    }

    public function enmiendaDe(): BelongsTo
    {
        return $this->belongsTo(self::class, 'enmienda_de_id');
    }

    public function enmiendas(): HasMany
    {
        return $this->hasMany(self::class, 'enmienda_de_id');
    }
}
