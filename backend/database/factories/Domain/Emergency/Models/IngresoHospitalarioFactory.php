<?php

namespace Database\Factories\Domain\Emergency\Models;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Emergency\Models\IngresoHospitalario;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<IngresoHospitalario>
 */
class IngresoHospitalarioFactory extends DomainFactory
{
    protected $model = IngresoHospitalario::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'episodio_clinico_id' => fn (array $attributes) => $this->relatedId(EpisodioClinico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'evaluacion_emergencia_id' => null,
            'solicitado_por_user_id' => null,
            'decidido_por_user_id' => null,
            'estado' => 'solicitado',
            'motivo' => 'Solicitud sintética de demostración.',
            'solicitado_en' => now(),
            'decidido_en' => null,
        ];
    }
}
