<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Especialidad;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Especialidad>
 */
class EspecialidadFactory extends DomainFactory
{
    protected $model = Especialidad::class;

    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->bothify('ESP-####'),
            'nombre' => 'Especialidad ficticia '.fake()->unique()->numerify('###'),
            'activa' => true,
        ];
    }
}
