<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Consultorio;
use App\Domain\Administration\Models\Departamento;
use App\Domain\Administration\Models\ServicioHospitalario;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Consultorio>
 */
class ConsultorioFactory extends DomainFactory
{
    protected $model = Consultorio::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'departamento_id' => fn (array $attributes) => $this->relatedId(Departamento::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'servicio_hospitalario_id' => fn (array $attributes) => $this->relatedId(ServicioHospitalario::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'codigo' => fake()->unique()->bothify('CON-####'),
            'nombre' => 'Consultorio ficticio '.fake()->unique()->numerify('###'),
            'estado' => 'activo',
        ];
    }
}
