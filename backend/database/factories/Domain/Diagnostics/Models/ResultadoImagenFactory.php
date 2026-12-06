<?php

namespace Database\Factories\Domain\Diagnostics\Models;

use App\Domain\Diagnostics\Models\OrdenImagen;
use App\Domain\Diagnostics\Models\ResultadoImagen;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<ResultadoImagen>
 */
class ResultadoImagenFactory extends DomainFactory
{
    protected $model = ResultadoImagen::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'orden_imagen_id' => fn (array $attributes) => $this->relatedId(OrdenImagen::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'radiologo_medico_id' => null,
            'hallazgos' => 'Descripción ficticia de demostración.',
            'impresion_diagnostica' => 'Sin interpretación clínica.',
            'estado' => 'borrador',
            'informado_en' => now(),
            'firmado_en' => null,
        ];
    }
}
