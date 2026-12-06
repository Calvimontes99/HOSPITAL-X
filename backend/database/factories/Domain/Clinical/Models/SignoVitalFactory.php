<?php

namespace Database\Factories\Domain\Clinical\Models;

use App\Domain\Clinical\Models\SignoVital;
use App\Domain\Clinical\Models\Triaje;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<SignoVital>
 */
class SignoVitalFactory extends DomainFactory
{
    protected $model = SignoVital::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'triaje_id' => fn (array $attributes) => $this->relatedId(Triaje::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'valoracion_enfermeria_id' => null,
            'registrado_por_user_id' => null,
            'tipo' => 'frecuencia_cardiaca',
            'valor' => 1,
            'unidad' => 'DEMO',
            'medido_en' => now(),
        ];
    }
}
