<?php

namespace Database\Factories\Domain\Diagnostics\Models;

use App\Domain\Diagnostics\Models\CatalogoEstudio;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Diagnostics\Models\OrdenMedicaItem;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<OrdenMedicaItem>
 */
class OrdenMedicaItemFactory extends DomainFactory
{
    protected $model = OrdenMedicaItem::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'orden_medica_id' => fn (array $attributes) => $this->relatedId(OrdenMedica::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'estudio_id' => fn () => $this->relatedId(CatalogoEstudio::class),
            'estado' => 'ordenado',
            'indicaciones' => 'Elemento de orden sintético.',
        ];
    }
}
