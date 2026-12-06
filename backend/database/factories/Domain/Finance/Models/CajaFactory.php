<?php

namespace Database\Factories\Domain\Finance\Models;

use App\Domain\Finance\Models\Caja;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Caja>
 */
class CajaFactory extends DomainFactory
{
    protected $model = Caja::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'codigo' => fake()->unique()->bothify('CASH-####'),
            'nombre' => 'Caja ficticia de prueba',
            'estado' => 'activa',
        ];
    }
}
