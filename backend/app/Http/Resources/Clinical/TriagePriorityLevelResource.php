<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TriagePriorityLevelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'nivel_prioridad' => $this->nivel_prioridad,
            'codigo' => $this->codigo,
            'nombre' => $this->nombre,
            'criterios' => $this->criterios,
        ];
    }
}
