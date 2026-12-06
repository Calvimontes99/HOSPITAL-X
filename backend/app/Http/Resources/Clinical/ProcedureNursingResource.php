<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProcedureNursingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'codigo' => $this->codigo,
            'nombre' => $this->nombre,
            'resultado' => $this->resultado,
            'realizado_en' => $this->realizado_en?->toIso8601String(),
            'realizado_por_enfermero_id' => $this->realizado_por_enfermero_id,
        ];
    }
}
