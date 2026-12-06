<?php

namespace Database\Factories\Domain\Diagnostics\Models;

use App\Domain\Diagnostics\Models\OrdenLaboratorio;
use App\Domain\Diagnostics\Models\OrdenMedicaItem;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<OrdenLaboratorio>
 */
class OrdenLaboratorioFactory extends DomainFactory
{
    protected $model = OrdenLaboratorio::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'orden_medica_item_id' => fn (array $attributes) => $this->relatedId(OrdenMedicaItem::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'estado' => 'ordenada',
            'ayuno_requerido' => false,
            'observaciones' => 'Orden sintética para pruebas.',
            'recolectada_en' => null,
            'resultada_en' => null,
            'verificada_en' => null,
        ];
    }
}
