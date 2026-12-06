<?php

namespace Database\Factories\Domain\Admissions\Models;

use App\Domain\Admissions\Models\PantallaDigital;
use App\Domain\Admissions\Models\Turno;
use App\Domain\Admissions\Models\TurnoLlamado;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<TurnoLlamado>
 */
class TurnoLlamadoFactory extends DomainFactory
{
    protected $model = TurnoLlamado::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'turno_id' => fn (array $attributes) => $this->relatedId(Turno::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'pantalla_digital_id' => fn (array $attributes) => $this->relatedId(PantallaDigital::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'llamado_por_user_id' => null,
            'secuencia' => 1,
            'resultado' => 'anunciado',
            'llamado_en' => now(),
        ];
    }
}
