<?php

namespace Database\Factories\Domain\Admissions\Models;

use App\Domain\Admissions\Models\ColaAtencion;
use App\Domain\Admissions\Models\ConfiguracionTurno;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<ConfiguracionTurno>
 */
class ConfiguracionTurnoFactory extends DomainFactory
{
    protected $model = ConfiguracionTurno::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'cola_atencion_id' => fn (array $attributes) => $this->relatedId(ColaAtencion::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'prefijo' => fake()->unique()->bothify('Q##'),
            'reinicio' => 'diario',
            'siguiente_numero' => 1,
            'ultima_fecha' => null,
        ];
    }
}
