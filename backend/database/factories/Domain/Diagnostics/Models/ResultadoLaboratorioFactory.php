<?php

namespace Database\Factories\Domain\Diagnostics\Models;

use App\Domain\Diagnostics\Models\MuestraLaboratorio;
use App\Domain\Diagnostics\Models\OrdenLaboratorio;
use App\Domain\Diagnostics\Models\ResultadoLaboratorio;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<ResultadoLaboratorio>
 */
class ResultadoLaboratorioFactory extends DomainFactory
{
    protected $model = ResultadoLaboratorio::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'orden_laboratorio_id' => fn (array $attributes) => $this->relatedId(OrdenLaboratorio::class, [
                'hospital_id' => $attributes['hospital_id'],
            ]),
            'muestra_id' => fn (array $attributes) => $this->relatedId(MuestraLaboratorio::class, [
                'hospital_id' => $attributes['hospital_id'],
                'orden_laboratorio_id' => $attributes['orden_laboratorio_id'],
            ]),
            'verificado_por_user_id' => null,
            'analito' => 'DEMO-SIN-VALOR-CLINICO',
            'valor_numerico' => null,
            'valor_textual' => 'Resultado sintético; no usar clínicamente.',
            'unidad' => null,
            'referencia' => null,
            'anormalidad' => 'no_aplica',
            'estado' => 'borrador',
            'resultado_en' => now(),
            'verificado_en' => null,
            'comentario' => 'Dato de prueba sin interpretación clínica.',
        ];
    }
}
