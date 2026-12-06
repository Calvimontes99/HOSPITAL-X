<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Cama;
use App\Domain\Administration\Models\Habitacion;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Cama>
 */
class CamaFactory extends DomainFactory
{
    protected $model = Cama::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'habitacion_id' => fn (array $attributes) => $this->relatedId(Habitacion::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'codigo' => fake()->unique()->bothify('CAM-####'),
            'estado' => 'disponible',
        ];
    }
}
