<?php

namespace Database\Factories\Domain\Diagnostics\Models;

use App\Domain\Diagnostics\Models\MuestraLaboratorio;
use App\Domain\Diagnostics\Models\OrdenLaboratorio;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<MuestraLaboratorio>
 */
class MuestraLaboratorioFactory extends DomainFactory
{
    protected $model = MuestraLaboratorio::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'orden_laboratorio_id' => fn (array $attributes) => $this->relatedId(OrdenLaboratorio::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'recolectada_por_personal_id' => null,
            'codigo_barras' => fake()->unique()->bothify('DEMO-SAMPLE-########'),
            'tipo_muestra' => 'muestra sintética',
            'estado' => 'pendiente',
            'recolectada_en' => null,
            'recibida_en' => null,
            'motivo_rechazo' => null,
        ];
    }
}
