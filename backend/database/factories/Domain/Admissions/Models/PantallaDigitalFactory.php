<?php

namespace Database\Factories\Domain\Admissions\Models;

use App\Domain\Admissions\Models\PantallaDigital;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<PantallaDigital>
 */
class PantallaDigitalFactory extends DomainFactory
{
    protected $model = PantallaDigital::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'codigo' => fake()->unique()->bothify('SCREEN-####'),
            'nombre' => 'Pantalla ficticia de turnos',
            'ubicacion' => 'Área de pruebas',
            'estado' => 'activa',
            'configuracion' => ['modo' => 'demo'],
        ];
    }
}
