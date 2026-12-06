<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\PersonalHospitalario;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Medico>
 */
class MedicoFactory extends DomainFactory
{
    protected $model = Medico::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'personal_hospitalario_id' => fn (array $attributes) => $this->relatedId(PersonalHospitalario::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'matricula_profesional' => fake()->unique()->bothify('DEMO-MED-#####'),
            'entidad_emisora_matricula' => 'Registro ficticio',
            'estado' => 'activo',
        ];
    }
}
