<?php

namespace Database\Factories\Domain\Clinical\Models;

use App\Domain\Administration\Models\Enfermero;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Models\Triaje;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Triaje>
 */
class TriajeFactory extends DomainFactory
{
    protected $model = Triaje::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'episodio_clinico_id' => fn (array $attributes) => $this->relatedId(EpisodioClinico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'enfermero_id' => fn (array $attributes) => $this->relatedId(Enfermero::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'registrado_por_user_id' => null,
            'nivel_prioridad' => fake()->numberBetween(1, 5),
            'motivo_consulta' => 'Motivo ficticio de prueba, sin valor clínico.',
            'evaluacion' => null,
            'estado' => 'pendiente',
            'evaluado_en' => null,
        ];
    }
}
