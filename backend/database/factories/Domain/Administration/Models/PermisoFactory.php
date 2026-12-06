<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Permiso;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Permiso>
 */
class PermisoFactory extends DomainFactory
{
    protected $model = Permiso::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->slug(2),
            'guard_name' => 'web',
        ];
    }
}
