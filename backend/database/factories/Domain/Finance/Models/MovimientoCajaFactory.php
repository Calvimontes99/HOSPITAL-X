<?php

namespace Database\Factories\Domain\Finance\Models;

use App\Domain\Finance\Models\Caja;
use App\Domain\Finance\Models\MovimientoCaja;
use Database\Factories\DomainFactory;
use Illuminate\Support\Str;

/**
 * @extends DomainFactory<MovimientoCaja>
 */
class MovimientoCajaFactory extends DomainFactory
{
    protected $model = MovimientoCaja::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'caja_id' => fn (array $attributes) => $this->relatedId(Caja::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'pago_id' => null,
            'registrado_por_user_id' => null,
            'tipo' => 'ingreso',
            'monto' => 1,
            'moneda' => 'BOB',
            'llave_idempotencia' => 'DEMO-'.Str::uuid(),
            'descripcion' => 'Movimiento sintético de prueba',
            'ocurrido_en' => now(),
        ];
    }
}
