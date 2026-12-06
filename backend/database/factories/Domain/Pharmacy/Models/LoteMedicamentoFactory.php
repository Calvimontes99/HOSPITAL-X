<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\LoteMedicamento;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<LoteMedicamento>
 */
class LoteMedicamentoFactory extends DomainFactory
{
    protected $model = LoteMedicamento::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'presentacion_medicamento_id' => fn () => $this->relatedId(PresentacionMedicamento::class),
            'compra_item_id' => null,
            'numero_lote' => fake()->unique()->bothify('DEMO-LOT-########'),
            'fecha_vencimiento' => now()->addYears(5)->toDateString(),
            'estado' => 'disponible',
        ];
    }
}
