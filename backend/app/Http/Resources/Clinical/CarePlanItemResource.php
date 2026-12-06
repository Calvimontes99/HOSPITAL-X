<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CarePlanItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'tipo' => $this->tipo,
            'objetivo' => $this->objetivo,
            'intervencion' => $this->intervencion,
            'programado_en' => $this->programado_en?->toIso8601String(),
            'completado_en' => $this->completado_en?->toIso8601String(),
            'estado' => $this->estado,
            'resultado' => $this->resultado,
        ];
    }
}
