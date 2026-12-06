<?php

namespace App\Http\Resources\Emergency;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmergencyEvaluationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'episodio_clinico_id' => $this->episodio_clinico_id,
            'consulta_medica_id' => $this->consulta_medica_id,
            'tipo' => $this->tipo,
            'prioridad' => $this->prioridad?->value,
            'hallazgos' => $this->hallazgos,
            'medico_id' => $this->evaluado_por_medico_id,
            'evaluado_en' => $this->evaluado_en?->toIso8601String(),
        ];
    }
}
