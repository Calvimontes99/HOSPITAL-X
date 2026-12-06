<?php

namespace Database\Factories\Domain\Finance\Models;

use App\Domain\Finance\Models\Factura;
use App\Domain\Finance\Models\FacturaItem;
use App\Domain\Finance\Models\ServicioTarifa;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<FacturaItem>
 */
class FacturaItemFactory extends DomainFactory
{
    protected $model = FacturaItem::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'factura_id' => fn (array $attributes) => $this->relatedId(Factura::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'servicio_tarifa_id' => fn (array $attributes) => $this->relatedId(ServicioTarifa::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'orden_medica_item_id' => null,
            'descripcion' => 'Cargo ficticio de prueba',
            'cantidad' => 1,
            'precio_unitario' => 1,
            'descuento' => 0,
            'impuesto' => 0,
            'estado' => 'activo',
        ];
    }
}
