<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VitalSignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $triage = $this->triaje_id !== null;

        return [
            'id' => $this->getKey(),
            'origen_tipo' => $triage ? 'triaje' : 'valoracion_enfermeria',
            'origen_id' => $triage ? $this->triaje_id : $this->valoracion_enfermeria_id,
            'tipo' => $this->tipo,
            'valor' => $this->valor,
            'unidad' => $this->unidad,
            'medido_en' => $this->medido_en?->toIso8601String(),
            'registrado_por_user_id' => $this->registrado_por_user_id,
        ];
    }
}
