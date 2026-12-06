<?php

namespace Database\Factories\Domain\Clinical\Models;

use App\Domain\Administration\Models\Enfermero;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Models\RegistroEnfermeria;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<RegistroEnfermeria>
 */
class RegistroEnfermeriaFactory extends DomainFactory
{
    protected $model = RegistroEnfermeria::class;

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
            'tipo' => 'observacion',
            'nota' => 'Registro ficticio de demostración, sin valor clínico.',
            'registrado_en' => now(),
        ];
    }
}
