<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Sede;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Sede>
 */
class SedeFactory extends DomainFactory
{
    protected $model = Sede::class;

    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->bothify('HX-####'),
            'nombre' => 'Sede ficticia '.fake()->unique()->numerify('###'),
            'zona_horaria' => 'America/La_Paz',
            'estado' => 'activa',
        ];
    }
}
