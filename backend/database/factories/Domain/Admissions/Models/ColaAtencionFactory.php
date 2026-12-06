<?php

namespace Database\Factories\Domain\Admissions\Models;

use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\ColaAtencion;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<ColaAtencion>
 */
class ColaAtencionFactory extends DomainFactory
{
    protected $model = ColaAtencion::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'servicio_hospitalario_id' => fn (array $attributes) => $this->relatedId(ServicioHospitalario::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'codigo' => fake()->unique()->bothify('QUEUE-####'),
            'nombre' => 'Cola ficticia de atención',
            'estado' => 'activa',
        ];
    }
}
