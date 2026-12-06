<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Administration\Models\Especialidad;
use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Enums\ConsultaEstado;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Emergency\Models\EmergenciaEvaluacion;
use App\Domain\Pharmacy\Models\Receta;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConsultaMedica extends HospitalModel
{
    protected $table = 'consultas_medicas';

    protected function casts(): array
    {
        return [
            'estado' => ConsultaEstado::class,
            'iniciada_en' => 'immutable_datetime',
            'finalizada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function medico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'medico_id');
    }

    public function especialidad(): BelongsTo
    {
        return $this->belongsTo(Especialidad::class, 'especialidad_id');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_hospitalario_id');
    }

    public function diagnosticos(): HasMany
    {
        return $this->hasMany(Diagnostico::class, 'consulta_medica_id');
    }

    public function tratamientos(): HasMany
    {
        return $this->hasMany(Tratamiento::class, 'consulta_medica_id');
    }

    public function evoluciones(): HasMany
    {
        return $this->hasMany(EvolucionMedica::class, 'consulta_medica_id')
            ->orderBy('registrada_en')
            ->orderBy('id');
    }

    public function ordenes(): HasMany
    {
        return $this->hasMany(OrdenMedica::class, 'consulta_medica_id');
    }

    public function recetas(): HasMany
    {
        return $this->hasMany(Receta::class, 'consulta_medica_id');
    }

    public function evaluacionesEmergencia(): HasMany
    {
        return $this->hasMany(EmergenciaEvaluacion::class, 'consulta_medica_id');
    }
}
