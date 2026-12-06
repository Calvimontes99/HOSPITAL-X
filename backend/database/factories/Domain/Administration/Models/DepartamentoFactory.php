<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Departamento;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Departamento>
 */
class DepartamentoFactory extends DomainFactory
{
    protected $model = Departamento::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'codigo' => fake()->unique()->bothify('DEP-####'),
            'nombre' => 'Departamento ficticio '.fake()->unique()->numerify('###'),
            'estado' => 'activo',
        ];
    }
}
