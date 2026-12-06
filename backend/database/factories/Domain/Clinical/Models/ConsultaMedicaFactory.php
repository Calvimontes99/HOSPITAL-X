<?php

namespace Database\Factories\Domain\Clinical\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Models\ConsultaMedica;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<ConsultaMedica>
 */
class ConsultaMedicaFactory extends DomainFactory
{
    protected $model = ConsultaMedica::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'episodio_clinico_id' => fn (array $attributes) => $this->relatedId(EpisodioClinico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'medico_id' => fn (array $attributes) => $this->relatedId(Medico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'especialidad_id' => null,
            'servicio_hospitalario_id' => fn (array $attributes) => $this->relatedId(ServicioHospitalario::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'tipo' => 'consulta',
            'estado' => 'en_curso',
            'motivo_consulta' => 'Consulta ficticia para pruebas.',
            'iniciada_en' => now(),
            'finalizada_en' => null,
        ];
    }
}
