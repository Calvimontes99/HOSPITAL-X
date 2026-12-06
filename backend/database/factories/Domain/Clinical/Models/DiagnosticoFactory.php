<?php

namespace Database\Factories\Domain\Clinical\Models;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Models\Diagnostico;
use App\Domain\PatientRegistry\Models\CatalogoDiagnostico;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Diagnostico>
 */
class DiagnosticoFactory extends DomainFactory
{
    protected $model = Diagnostico::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'episodio_clinico_id' => fn (array $attributes) => $this->relatedId(EpisodioClinico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'consulta_medica_id' => null,
            'catalogo_diagnostico_id' => fn () => $this->relatedId(CatalogoDiagnostico::class),
            'registrado_por_user_id' => null,
            'es_principal' => false,
            'certeza' => 'presuntivo',
            'observaciones' => 'Dato diagnóstico ficticio de prueba.',
            'registrado_en' => now(),
        ];
    }
}
