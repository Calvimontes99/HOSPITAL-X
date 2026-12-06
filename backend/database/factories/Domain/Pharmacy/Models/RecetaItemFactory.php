<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use App\Domain\Pharmacy\Models\Receta;
use App\Domain\Pharmacy\Models\RecetaItem;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<RecetaItem>
 */
class RecetaItemFactory extends DomainFactory
{
    protected $model = RecetaItem::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'receta_id' => fn (array $attributes) => $this->relatedId(Receta::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'presentacion_medicamento_id' => fn () => $this->relatedId(PresentacionMedicamento::class),
            'dosis' => 1,
            'unidad_dosis' => 'unidad de prueba',
            'via_administracion' => 'no_aplica',
            'frecuencia' => 'simulada',
            'duracion_dias' => 1,
            'cantidad_prescrita' => 1,
            'indicaciones' => 'Dato ficticio de prueba; no usar.',
        ];
    }
}
