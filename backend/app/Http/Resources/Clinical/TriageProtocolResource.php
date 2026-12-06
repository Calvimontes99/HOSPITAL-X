<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TriageProtocolResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'codigo' => $this->codigo,
            'version' => $this->version,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'signos_requeridos' => $this->signos_requeridos,
            'estado' => $this->estado?->value,
            'aprobado_por_user_id' => $this->aprobado_por_user_id,
            'activado_en' => $this->activado_en?->toIso8601String(),
            'niveles' => TriagePriorityLevelResource::collection($this->whenLoaded('niveles')),
        ];
    }
}
