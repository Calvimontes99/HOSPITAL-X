<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Pharmacy\Models\Compra;
use App\Domain\Pharmacy\Models\Proveedor;
use Database\Factories\DomainFactory;
use Illuminate\Support\Str;

/**
 * @extends DomainFactory<Compra>
 */
class CompraFactory extends DomainFactory
{
    protected $model = Compra::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'proveedor_id' => fn () => $this->relatedId(Proveedor::class),
            'solicitado_por_user_id' => null,
            'numero_compra' => 'COMPRA-TEST-'.Str::uuid(),
            'estado' => 'borrador',
            'fecha_orden' => null,
            'fecha_esperada' => null,
            'fecha_recepcion' => null,
            'moneda' => 'BOB',
            'observaciones' => 'Compra ficticia para pruebas.',
        ];
    }
}
