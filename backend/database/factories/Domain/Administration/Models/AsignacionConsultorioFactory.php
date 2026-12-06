<?php

namespace Database\Factories\Domain\Administration\Models;

use App\Domain\Administration\Models\AsignacionConsultorio;
use App\Domain\Administration\Models\Consultorio;
use App\Domain\Administration\Models\Medico;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<AsignacionConsultorio>
 */
class AsignacionConsultorioFactory extends DomainFactory
{
    protected $model = AsignacionConsultorio::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'medico_id' => fn (array $attributes) => $this->relatedId(Medico::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'consultorio_id' => fn (array $attributes) => $this->relatedId(Consultorio::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'inicia_en' => now(),
            'termina_en' => null,
            'estado' => 'activa',
        ];
    }
}
