<?php

namespace Database\Factories\Domain\Admissions\Models;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\PatientRegistry\Models\Paciente;
use Database\Factories\DomainFactory;
use Illuminate\Support\Str;

/**
 * @extends DomainFactory<EpisodioClinico>
 */
class EpisodioClinicoFactory extends DomainFactory
{
    protected $model = EpisodioClinico::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'paciente_id' => fn () => $this->relatedId(Paciente::class),
            'cita_id' => null,
            'creado_por_user_id' => null,
            'codigo_episodio' => 'E-TEST-'.Str::uuid(),
            'tipo' => 'ambulatorio',
            'estado' => 'abierto',
            'iniciado_en' => now(),
            'cerrado_en' => null,
            'motivo_ingreso' => 'Motivo sintético de demostración.',
        ];
    }
}
