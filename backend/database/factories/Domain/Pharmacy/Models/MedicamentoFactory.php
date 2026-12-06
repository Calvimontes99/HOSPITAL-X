<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\CategoriaMedicamento;
use App\Domain\Pharmacy\Models\Medicamento;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Medicamento>
 */
class MedicamentoFactory extends DomainFactory
{
    protected $model = Medicamento::class;

    public function definition(): array
    {
        return [
            'categoria_medicamento_id' => fn () => $this->relatedId(CategoriaMedicamento::class),
            'codigo' => fake()->unique()->bothify('DEMO-MED-####'),
            'nombre_generico' => 'Producto ficticio de prueba',
            'nombre_comercial' => 'No usar - solo pruebas',
            'principio_activo' => 'Sustancia sintética',
            'controlado' => false,
            'activo' => true,
        ];
    }
}
