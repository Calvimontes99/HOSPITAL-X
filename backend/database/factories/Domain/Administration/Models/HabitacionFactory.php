<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Departamento;
use App\Domain\Administration\Models\Habitacion;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Habitacion>
 */
class HabitacionFactory extends DomainFactory
{
    protected $model = Habitacion::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'departamento_id' => fn (array $attributes) => $this->relatedId(Departamento::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'codigo' => fake()->unique()->bothify('HAB-####'),
            'nombre' => 'Habitación ficticia',
            'tipo' => 'general',
            'estado' => 'activa',
        ];
    }
}
