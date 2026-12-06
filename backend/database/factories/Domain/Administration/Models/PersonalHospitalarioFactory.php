<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\Departamento;
use App\Domain\Administration\Models\PersonalHospitalario;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<PersonalHospitalario>
 */
class PersonalHospitalarioFactory extends DomainFactory
{
    protected $model = PersonalHospitalario::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'user_id' => null,
            'departamento_id' => null,
            'codigo_empleado' => fake()->unique()->bothify('EMP-#####'),
            'nombres' => fake()->firstName(),
            'apellidos' => fake()->lastName(),
            'segundo_apellido' => null,
            'titulo_cargo' => 'Personal ficticio',
            'telefono' => null,
            'correo' => null,
            'fecha_contratacion' => now()->toDateString(),
            'fecha_baja' => null,
            'estado' => 'activo',
        ];
    }

    public function assignedToDepartment(): static
    {
        return $this->state(fn (array $attributes) => [
            'departamento_id' => $this->relatedId(Departamento::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
        ]);
    }
}
