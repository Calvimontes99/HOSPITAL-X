<?php

namespace App\Domain\PatientRegistry\Models;

use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PacienteIdentificacionTemporal extends HospitalModel
{
    protected $table = 'pacientes_identificaciones_temporales';

    protected function casts(): array
    {
        return [
            'emitida_en' => 'immutable_datetime',
            'resuelta_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function resueltoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelto_por_user_id');
    }

    public function resueltoA(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'resuelto_a_paciente_id');
    }

    public function ingresoEmergencia(): BelongsTo
    {
        return $this->belongsTo(EmergenciaIngreso::class, 'emergencia_ingreso_id');
    }
}
