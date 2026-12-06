<?php

namespace Database\Factories\Domain\Emergency\Models;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Emergency\Models\Hospitalizacion;
use App\Domain\Emergency\Models\IngresoHospitalario;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Hospitalizacion>
 */
class HospitalizacionFactory extends DomainFactory
{
    protected $model = Hospitalizacion::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'episodio_clinico_id' => fn (array $attributes) => $this->relatedId(EpisodioClinico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'ingreso_hospitalario_id' => function (array $attributes): int {
                return $this->relatedId(IngresoHospitalario::class, [
                    'hospital_id' => $attributes['hospital_id'],
                    'episodio_clinico_id' => $attributes['episodio_clinico_id'],
                    'estado' => 'aceptado',
                    'decidido_en' => now(),
                ]);
            },
            'estado' => 'admitida',
            'admitido_en' => now(),
            'alta_en' => null,
        ];
    }
}
