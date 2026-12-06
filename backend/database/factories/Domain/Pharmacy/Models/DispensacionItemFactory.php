<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\Dispensacion;
use App\Domain\Pharmacy\Models\DispensacionItem;
use App\Domain\Pharmacy\Models\LoteMedicamento;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use App\Domain\Pharmacy\Models\Receta;
use App\Domain\Pharmacy\Models\RecetaItem;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<DispensacionItem>
 */
class DispensacionItemFactory extends DomainFactory
{
    protected $model = DispensacionItem::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'receta_id' => fn (array $attributes) => $this->relatedId(Receta::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'presentacion_medicamento_id' => fn () => $this->relatedId(PresentacionMedicamento::class),
            'dispensacion_id' => fn (array $attributes) => $this->relatedId(Dispensacion::class, [
                'hospital_id' => $attributes['hospital_id'],
                'receta_id' => $attributes['receta_id'],
            ]),
            'receta_item_id' => fn (array $attributes) => $this->relatedId(RecetaItem::class, [
                'hospital_id' => $attributes['hospital_id'],
                'receta_id' => $attributes['receta_id'],
                'presentacion_medicamento_id' => $attributes['presentacion_medicamento_id'],
            ]),
            'lote_medicamento_id' => fn (array $attributes) => $this->relatedId(LoteMedicamento::class, [
                'hospital_id' => $attributes['hospital_id'],
                'presentacion_medicamento_id' => $attributes['presentacion_medicamento_id'],
            ]),
            'cantidad' => 1,
            'costo_unitario' => 0,
        ];
    }
}
