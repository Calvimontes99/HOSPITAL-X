<?php

namespace Database\Factories\Domain\PatientRegistry\Models;

use App\Domain\PatientRegistry\Models\HistoriaClinica;
use App\Domain\PatientRegistry\Models\Paciente;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<HistoriaClinica>
 */
class HistoriaClinicaFactory extends DomainFactory
{
    protected $model = HistoriaClinica::class;

    public function definition(): array
    {
        return [
            'paciente_id' => fn () => $this->relatedId(Paciente::class),
            'numero_historia' => fake()->unique()->bothify('HC-TEST-########'),
            'estado' => 'activa',
            'abierta_en' => now(),
            'cerrada_en' => null,
        ];
    }
}
