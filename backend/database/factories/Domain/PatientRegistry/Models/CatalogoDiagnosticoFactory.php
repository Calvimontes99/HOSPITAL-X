<?php

namespace Database\Factories\Domain\PatientRegistry\Models;

use App\Domain\PatientRegistry\Models\CatalogoDiagnostico;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<CatalogoDiagnostico>
 */
class CatalogoDiagnosticoFactory extends DomainFactory
{
    protected $model = CatalogoDiagnostico::class;

    public function definition(): array
    {
        return [
            'diagnostico_padre_id' => null,
            'sistema_codificacion' => 'hospital-x-test',
            'codigo' => fake()->unique()->bothify('DX-####'),
            'descripcion' => 'Registro diagnóstico sintético, sin significado clínico.',
            'activo' => true,
        ];
    }
}
