<?php

namespace Database\Factories\Domain\PatientRegistry\Models;

use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\PatientRegistry\Models\PacienteIdentificacionTemporal;
use Database\Factories\DomainFactory;
use Illuminate\Support\Str;

/**
 * @extends DomainFactory<PacienteIdentificacionTemporal>
 */
class PacienteIdentificacionTemporalFactory extends DomainFactory
{
    protected $model = PacienteIdentificacionTemporal::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'paciente_id' => fn () => $this->relatedId(Paciente::class, [
                'estado_identidad' => 'temporal',
            ]),
            'resuelto_por_user_id' => null,
            'codigo_temporal' => 'TMP-'.Str::upper((string) Str::ulid()),
            'estado' => 'activa',
            'emitida_en' => now(),
            'resuelta_en' => null,
            'emergencia_ingreso_id' => null,
            'resuelto_a_paciente_id' => null,
        ];
    }
}
