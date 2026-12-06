<?php

namespace Database\Factories\Domain\Emergency\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Emergency\Models\EmergenciaEvaluacion;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<EmergenciaEvaluacion>
 */
class EmergenciaEvaluacionFactory extends DomainFactory
{
    protected $model = EmergenciaEvaluacion::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'episodio_clinico_id' => fn (array $attributes) => $this->relatedId(EpisodioClinico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'emergencia_ingreso_id' => fn (array $attributes) => $this->relatedId(EmergenciaIngreso::class, [
                'hospital_id' => $attributes['hospital_id'],
                'episodio_clinico_id' => $attributes['episodio_clinico_id'],
            ]),
            'consulta_medica_id' => null,
            'evaluado_por_medico_id' => fn (array $attributes) => $this->relatedId(Medico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'tipo' => 'primaria',
            'prioridad' => 'no_urgente',
            'hallazgos' => 'Evaluación ficticia sin contenido clínico.',
            'evaluado_en' => now(),
        ];
    }
}
