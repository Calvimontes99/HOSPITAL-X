<?php

namespace Database\Factories\Domain\Admissions\Models;

use App\Domain\Admissions\Models\ColaAtencion;
use App\Domain\Admissions\Models\Ficha;
use App\Domain\Admissions\Models\Turno;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Turno>
 */
class TurnoFactory extends DomainFactory
{
    protected $model = Turno::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'ficha_id' => fn (array $attributes) => $this->relatedId(Ficha::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'cola_atencion_id' => fn (array $attributes) => $this->relatedId(ColaAtencion::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'estado_atencion_id' => fn () => $this->waitingStateId(),
            'numero_intento' => 1,
            'fecha' => now()->toDateString(),
            'numero' => fake()->unique()->numberBetween(1, 2000000000),
            'prioridad' => 0,
            'ingresado_en' => now(),
            'iniciado_en' => null,
            'finalizado_en' => null,
        ];
    }
}
