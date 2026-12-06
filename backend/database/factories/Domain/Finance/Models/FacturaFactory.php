<?php

namespace Database\Factories\Domain\Finance\Models;

use App\Domain\Administration\Models\Sede;
use App\Domain\Finance\Models\Factura;
use App\Domain\PatientRegistry\Models\Paciente;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Factura>
 */
class FacturaFactory extends DomainFactory
{
    protected $model = Factura::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->relatedId(Sede::class),
            'paciente_id' => fn () => $this->relatedId(Paciente::class),
            'episodio_clinico_id' => null,
            'convenio_id' => null,
            'emitida_por_user_id' => null,
            'numero_factura' => fake()->unique()->bothify('FACT-TEST-########'),
            'estado' => 'borrador',
            'moneda' => 'BOB',
            'subtotal' => 0,
            'descuento_total' => 0,
            'impuesto_total' => 0,
            'total' => 0,
            'emitida_en' => null,
            'anulada_en' => null,
            'motivo_anulacion' => null,
        ];
    }
}
