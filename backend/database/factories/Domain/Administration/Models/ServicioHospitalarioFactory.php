<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Departamento;
use App\Domain\Administration\Models\ServicioHospitalario;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<ServicioHospitalario>
 */
class ServicioHospitalarioFactory extends DomainFactory
{
    protected $model = ServicioHospitalario::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'departamento_id' => fn (array $attributes) => $this->relatedId(Departamento::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'codigo' => fake()->unique()->bothify('SRV-####'),
            'nombre' => 'Servicio ficticio '.fake()->unique()->numerify('###'),
            'tipo' => 'clinico',
            'estado' => 'activo',
        ];
    }
}
