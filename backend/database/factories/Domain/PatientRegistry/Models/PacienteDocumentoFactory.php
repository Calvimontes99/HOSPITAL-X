<?php

namespace Database\Factories\Domain\PatientRegistry\Models;

use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\PatientRegistry\Models\PacienteDocumento;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<PacienteDocumento>
 */
class PacienteDocumentoFactory extends DomainFactory
{
    protected $model = PacienteDocumento::class;

    public function definition(): array
    {
        return [
            'paciente_id' => fn () => $this->relatedId(Paciente::class),
            'tipo_documento' => 'otro',
            'pais_emisor' => 'ZZ',
            'numero_documento' => fake()->unique()->bothify('DEMO-DOC-########'),
            'complemento' => null,
            'es_principal' => true,
            'activo' => true,
            'verificado_en' => null,
            'vigente_hasta' => null,
        ];
    }
}
