<?php

namespace Database\Factories\Domain\Emergency\Models;

use App\Domain\Administration\Models\Cama;
use App\Domain\Emergency\Models\AsignacionCama;
use App\Domain\Emergency\Models\Hospitalizacion;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<AsignacionCama>
 */
class AsignacionCamaFactory extends DomainFactory
{
    protected $model = AsignacionCama::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'hospitalizacion_id' => fn (array $attributes) => $this->relatedId(Hospitalizacion::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'cama_id' => fn (array $attributes) => $this->relatedId(Cama::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'asignada_por_user_id' => null,
            'liberada_por_user_id' => null,
            'asignada_en' => now(),
            'liberada_en' => null,
            'motivo_liberacion' => null,
        ];
    }
}
