<?php

namespace Database\Factories\Domain\Admissions\Models;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Admissions\Models\Ficha;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Ficha>
 */
class FichaFactory extends DomainFactory
{
    protected $model = Ficha::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'episodio_clinico_id' => fn (array $attributes) => $this->relatedId(EpisodioClinico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'fecha_emision' => now()->toDateString(),
            'numero' => fake()->unique()->numberBetween(1, 2000000000),
            'estado' => 'emitida',
            'emitida_en' => now(),
        ];
    }
}
