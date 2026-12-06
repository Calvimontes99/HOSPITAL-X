<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\Compra;
use App\Domain\Pharmacy\Models\CompraItem;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<CompraItem>
 */
class CompraItemFactory extends DomainFactory
{
    protected $model = CompraItem::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'compra_id' => fn (array $attributes) => $this->relatedId(Compra::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'presentacion_medicamento_id' => fn () => $this->relatedId(PresentacionMedicamento::class),
            'cantidad_ordenada' => 1,
            'cantidad_recibida' => 0,
            'costo_unitario' => 0,
        ];
    }
}
