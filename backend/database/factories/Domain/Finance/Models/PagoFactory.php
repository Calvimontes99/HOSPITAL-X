<?php

namespace Database\Factories\Domain\Finance\Models;

use App\Domain\Finance\Models\Factura;
use App\Domain\Finance\Models\Pago;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Pago>
 */
class PagoFactory extends DomainFactory
{
    protected $model = Pago::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'factura_id' => fn (array $attributes) => $this->relatedId(Factura::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'recibido_por_user_id' => null,
            'metodo' => 'otro',
            'estado' => 'pendiente',
            'monto' => 1,
            'moneda' => 'BOB',
            'referencia' => null,
            'confirmado_en' => null,
            'reembolsado_en' => null,
        ];
    }
}
