<?php

namespace App\Http\Resources\Diagnostics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LaboratoryOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $item = $this->itemOrden;
        $medicalOrder = $item?->orden;

        return [
            'id' => $this->getKey(),
            'orden_medica_item_id' => $this->orden_medica_item_id,
            'estado' => $this->estado,
            'ayuno_requerido' => $this->ayuno_requerido,
            'recibida_en' => $this->recibida_en,
            'recibida_por_personal_id' => $this->recibida_por_personal_id,
            'recolectada_en' => $this->recolectada_en,
            'resultada_en' => $this->resultada_en,
            'verificada_en' => $this->verificada_en,
            'estudio' => [
                'id' => $item?->estudio?->getKey(),
                'codigo' => $item?->estudio?->codigo,
                'nombre' => $item?->estudio?->nombre,
            ],
            'orden' => [
                'id' => $medicalOrder?->getKey(),
                'codigo' => $medicalOrder?->codigo_orden,
                'prioridad' => $medicalOrder?->prioridad,
                'episodio_clinico_id' => $medicalOrder?->episodio_clinico_id,
                'paciente_id' => $medicalOrder?->episodio?->paciente_id,
            ],
            'muestras' => SampleResource::collection($this->whenLoaded('muestras')),
            'resultados' => LaboratoryResultResource::collection($this->whenLoaded('resultados')),
        ];
    }
}
