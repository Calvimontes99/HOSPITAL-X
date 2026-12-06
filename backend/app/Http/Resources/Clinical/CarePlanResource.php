<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CarePlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'episodio_clinico_id' => $this->episodio_clinico_id,
            'responsable_enfermero_id' => $this->responsable_enfermero_id,
            'estado' => $this->estado,
            'inicia_en' => $this->inicia_en?->toIso8601String(),
            'termina_en' => $this->termina_en?->toIso8601String(),
            'actividades' => CarePlanItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
