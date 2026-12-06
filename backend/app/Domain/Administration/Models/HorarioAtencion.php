<?php

namespace App\Domain\Administration\Models;

use App\Domain\Admissions\Models\Cita;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HorarioAtencion extends HospitalModel
{
    protected $table = 'horarios_atencion';

    protected function casts(): array
    {
        return [
            'dia_semana' => 'integer',
            'duracion_turno_minutos' => 'integer',
            'capacidad' => 'integer',
            'vigente_desde' => 'immutable_date',
            'vigente_hasta' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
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

    public function asignacionConsultorio(): BelongsTo
    {
        return $this->belongsTo(AsignacionConsultorio::class, 'asignacion_consultorio_id');
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'horario_atencion_id');
    }
}
