<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\LoteMedicamento;
use App\Domain\Pharmacy\Models\MovimientoInventario;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<MovimientoInventario>
 */
class MovimientoInventarioFactory extends DomainFactory
{
    protected $model = MovimientoInventario::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'presentacion_medicamento_id' => fn () => $this->relatedId(PresentacionMedicamento::class),
            'lote_medicamento_id' => fn (array $attributes) => $this->relatedId(LoteMedicamento::class, [
                'hospital_id' => $attributes['hospital_id'],
                'presentacion_medicamento_id' => $attributes['presentacion_medicamento_id'],
            ]),
            'compra_item_id' => null,
            'dispensacion_item_id' => null,
            'registrado_por_user_id' => null,
            'tipo' => 'ajuste',
            'direccion' => 'entrada',
            'cantidad' => 1,
            'costo_unitario' => 0,
            'referencia' => fake()->unique()->bothify('DEMO-MOV-########'),
            'movido_en' => now(),
        ];
    }
}
