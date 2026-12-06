<?php

namespace App\Domain\Emergency\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Emergency\Enums\EmergenciaEvaluacionPrioridad;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmergenciaEvaluacion extends HospitalModel
{
    protected $table = 'emergencias_evaluaciones';

    protected function casts(): array
    {
        return [
            'prioridad' => EmergenciaEvaluacionPrioridad::class,
            'evaluado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function ingresoEmergencia(): BelongsTo
    {
        return $this->belongsTo(EmergenciaIngreso::class, 'emergencia_ingreso_id');
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function consulta(): BelongsTo
    {
        return $this->belongsTo(ConsultaMedica::class, 'consulta_medica_id');
    }

    public function medico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'evaluado_por_medico_id');
    }

    public function ingresosHospitalarios(): HasMany
    {
        return $this->hasMany(IngresoHospitalario::class, 'evaluacion_emergencia_id');
    }
}
