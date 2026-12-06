<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\Proveedor;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Proveedor>
 */
class ProveedorFactory extends DomainFactory
{
    protected $model = Proveedor::class;

    public function definition(): array
    {
        return [
            'codigo_fiscal' => fake()->unique()->bothify('DEMO-####-####'),
            'nombre_legal' => 'Proveedor ficticio de pruebas',
            'nombre_comercial' => 'No operativo',
            'telefono' => null,
            'correo' => null,
            'direccion' => null,
            'activo' => true,
        ];
    }
}
