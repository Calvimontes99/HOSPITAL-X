<?php

namespace Database\Factories\Domain\Admissions\Models;

use App\Domain\Administration\Models\Especialidad;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\Cita;
use App\Domain\PatientRegistry\Models\Paciente;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Cita>
 */
class CitaFactory extends DomainFactory
{
    protected $model = Cita::class;

    public function definition(): array
    {
        $start = now()->addDay()->setTime(9, 0);

        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'paciente_id' => fn () => $this->relatedId(Paciente::class),
            'medico_id' => null,
            'especialidad_id' => fn () => $this->relatedId(Especialidad::class),
            'servicio_hospitalario_id' => fn (array $attributes) => $this->relatedId(ServicioHospitalario::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'horario_atencion_id' => null,
            'registrado_por_user_id' => null,
            'inicia_en' => $start,
            'termina_en' => $start->copy()->addMinutes(30),
            'estado' => 'programada',
            'motivo' => 'Motivo ficticio de prueba',
            'observaciones' => null,
        ];
    }
}
