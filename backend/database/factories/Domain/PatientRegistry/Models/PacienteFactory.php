<?php

namespace Database\Factories\Domain\PatientRegistry\Models;

use App\Domain\PatientRegistry\Models\Paciente;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Paciente>
 */
class PacienteFactory extends DomainFactory
{
    protected $model = Paciente::class;

    public function definition(): array
    {
        return [
            'codigo_paciente' => fake()->unique()->bothify('PAC-TEST-########'),
            'user_id' => null,
            'nombres' => fake()->firstName(),
            'apellidos' => fake()->lastName(),
            'segundo_apellido' => null,
            'fecha_nacimiento' => fake()->date(),
            'sexo' => fake()->randomElement(['femenino', 'masculino', 'intersexual', 'desconocido']),
            'genero' => null,
            'nacionalidad' => 'ZZ',
            'estado_identidad' => 'no_verificada',
            'estado' => 'activo',
            'fusionado_en_paciente_id' => null,
            'fallecido_en' => null,
        ];
    }
}
