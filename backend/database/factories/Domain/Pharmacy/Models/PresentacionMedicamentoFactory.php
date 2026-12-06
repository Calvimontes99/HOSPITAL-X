<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\Medicamento;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<PresentacionMedicamento>
 */
class PresentacionMedicamentoFactory extends DomainFactory
{
    protected $model = PresentacionMedicamento::class;

    public function definition(): array
    {
        return [
            'medicamento_id' => fn () => $this->relatedId(Medicamento::class),
            'forma_farmaceutica' => 'unidad de prueba',
            'concentracion' => 'DEMO-0',
            'unidad_dispensacion' => 'unidad',
            'activa' => true,
        ];
    }
}
