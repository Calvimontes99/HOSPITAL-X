<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\CategoriaMedicamento;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<CategoriaMedicamento>
 */
class CategoriaMedicamentoFactory extends DomainFactory
{
    protected $model = CategoriaMedicamento::class;

    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->bothify('CAT-####'),
            'nombre' => 'Categoría sintética de prueba',
            'activa' => true,
        ];
    }
}
