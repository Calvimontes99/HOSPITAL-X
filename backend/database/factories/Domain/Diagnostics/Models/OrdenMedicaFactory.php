<?php

namespace Database\Factories\Domain\Diagnostics\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Diagnostics\Models\OrdenMedica;
use Database\Factories\DomainFactory;
use Illuminate\Support\Str;

/**
 * @extends DomainFactory<OrdenMedica>
 */
class OrdenMedicaFactory extends DomainFactory
{
    protected $model = OrdenMedica::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'episodio_clinico_id' => fn (array $attributes) => $this->relatedId(EpisodioClinico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'medico_ordenante_id' => fn (array $attributes) => $this->relatedId(Medico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'consulta_medica_id' => fn (array $attributes) => $this->relatedId(ConsultaMedica::class, [
                'hospital_id' => $attributes['hospital_id'],
                'episodio_clinico_id' => $attributes['episodio_clinico_id'],
                'medico_id' => $attributes['medico_ordenante_id'],
            ]),
            'codigo_orden' => 'ORD-TEST-'.Str::uuid(),
            'prioridad' => 'rutina',
            'estado' => 'borrador',
            'ordenada_en' => null,
            'indicaciones' => 'Orden sintética de prueba.',
        ];
    }
}
