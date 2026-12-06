<?php

namespace Database\Factories\Domain\Pharmacy\Models;

use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Pharmacy\Models\Receta;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Receta>
 */
class RecetaFactory extends DomainFactory
{
    protected $model = Receta::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'consulta_medica_id' => fn (array $attributes) => $this->relatedId(ConsultaMedica::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'medico_prescriptor_id' => fn (array $attributes) => ConsultaMedica::query()
                ->whereKey($attributes['consulta_medica_id'])->value('medico_id'),
            'estado' => 'borrador',
            'emitida_en' => null,
            'firmada_en' => null,
            'indicaciones_generales' => 'Receta ficticia; no utilizar clínicamente.',
        ];
    }
}
