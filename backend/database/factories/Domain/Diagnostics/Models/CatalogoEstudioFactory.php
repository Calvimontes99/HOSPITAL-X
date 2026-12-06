<?php

namespace Database\Factories\Domain\Diagnostics\Models;

use App\Domain\Diagnostics\Models\CatalogoEstudio;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<CatalogoEstudio>
 */
class CatalogoEstudioFactory extends DomainFactory
{
    protected $model = CatalogoEstudio::class;

    public function definition(): array
    {
        return [
            'sistema_codificacion' => 'hospital-x-test',
            'codigo' => fake()->unique()->bothify('STUDY-####'),
            'nombre' => 'Estudio ficticio de prueba',
            'tipo' => 'laboratorio',
            'descripcion' => 'Elemento sintético de catálogo.',
            'requiere_ayuno' => false,
            'activo' => true,
        ];
    }

    public function imaging(): static
    {
        return $this->state(fn () => ['tipo' => 'imagen']);
    }
}
