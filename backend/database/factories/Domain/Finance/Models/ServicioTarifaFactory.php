<?php

namespace Database\Factories\Domain\Finance\Models;

use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Finance\Models\ServicioTarifa;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<ServicioTarifa>
 */
class ServicioTarifaFactory extends DomainFactory
{
    protected $model = ServicioTarifa::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'servicio_hospitalario_id' => fn (array $attributes) => $this->relatedId(ServicioHospitalario::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'estudio_id' => null,
            'codigo_tarifa' => fake()->unique()->bothify('TAR-####'),
            'descripcion' => 'Tarifa sintética de prueba',
            'precio' => 1,
            'moneda' => 'BOB',
            'vigente_desde' => now()->toDateString(),
            'vigente_hasta' => null,
            'activa' => true,
        ];
    }
}
