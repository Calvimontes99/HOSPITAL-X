<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\Dispensacion;
use App\Domain\Pharmacy\Models\Receta;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Dispensacion>
 */
class DispensacionFactory extends DomainFactory
{
    protected $model = Dispensacion::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'receta_id' => fn (array $attributes) => $this->relatedId(Receta::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'dispensado_por_personal_id' => null,
            'estado' => 'iniciada',
            'dispensada_en' => null,
            'observaciones' => 'Dispensación ficticia para pruebas.',
        ];
    }
}
