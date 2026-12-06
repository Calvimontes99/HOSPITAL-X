<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TriagePriorityHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'accion' => $this->accion,
            'nivel_anterior' => $this->estado_anterior['nivel_prioridad'] ?? null,
            'nivel_nuevo' => $this->estado_nuevo['nivel_prioridad'] ?? null,
            'justificacion' => $this->estado_nuevo['justificacion'] ?? null,
            'actor_user_id' => $this->actor_user_id,
            'ocurrido_en' => $this->ocurrido_en?->toIso8601String(),
        ];
    }
}
