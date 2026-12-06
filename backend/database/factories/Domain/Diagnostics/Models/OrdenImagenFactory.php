<?php

namespace Database\Factories\Domain\Diagnostics\Models;

use App\Domain\Diagnostics\Models\OrdenImagen;
use App\Domain\Diagnostics\Models\OrdenMedicaItem;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<OrdenImagen>
 */
class OrdenImagenFactory extends DomainFactory
{
    protected $model = OrdenImagen::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'orden_medica_item_id' => fn (array $attributes) => $this->relatedId(OrdenMedicaItem::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'modalidad' => 'DEMO',
            'estado' => 'ordenada',
            'programada_en' => null,
            'realizada_en' => null,
        ];
    }
}
