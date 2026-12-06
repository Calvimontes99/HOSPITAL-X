<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Rol;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Rol>
 */
class RolFactory extends DomainFactory
{
    protected $model = Rol::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'name' => fake()->unique()->slug(2),
            'guard_name' => 'web',
        ];
    }
}
