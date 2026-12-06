<?php

namespace Database\Factories\Domain\Emergency\Models;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<EmergenciaIngreso>
 */
class EmergenciaIngresoFactory extends DomainFactory
{
    protected $model = EmergenciaIngreso::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'episodio_clinico_id' => fn (array $attributes) => $this->relatedId(EpisodioClinico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'registrado_por_user_id' => null,
            'modo_llegada' => 'otro',
            'procedencia' => 'Procedencia ficticia',
            'estado' => 'registrado',
            'llegada_en' => now(),
            'registrado_en' => now(),
        ];
    }
}
