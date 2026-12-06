<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\AsignacionConsultorio;
use App\Domain\Administration\Models\Especialidad;
use App\Domain\Administration\Models\HorarioAtencion;
use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\ServicioHospitalario;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<HorarioAtencion>
 */
class HorarioAtencionFactory extends DomainFactory
{
    protected $model = HorarioAtencion::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'medico_id' => fn (array $attributes) => $this->relatedId(Medico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'especialidad_id' => fn () => $this->relatedId(Especialidad::class),
            'servicio_hospitalario_id' => fn (array $attributes) => $this->relatedId(ServicioHospitalario::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'asignacion_consultorio_id' => fn (array $attributes) => $this->relatedId(AsignacionConsultorio::class, [
                'hospital_id' => $attributes['hospital_id'],
                'medico_id' => $attributes['medico_id'],
            ]),
            'dia_semana' => 1,
            'hora_inicio' => '08:00',
            'hora_fin' => '17:00',
            'duracion_turno_minutos' => 30,
            'capacidad' => 10,
            'vigente_desde' => now()->toDateString(),
            'vigente_hasta' => null,
            'estado' => 'activo',
        ];
    }
}
