<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MedicationAdministrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'receta_id' => $this->receta_id,
            'receta_item_id' => $this->receta_item_id,
            'estado' => $this->estado?->value,
            'dosis_administrada' => $this->dosis_administrada,
            'unidad_dosis' => $this->unidad_dosis,
            'administrado_en' => $this->administrado_en?->toIso8601String(),
            'motivo_omision' => $this->motivo_omision,
            'observaciones' => $this->observaciones,
            'administrado_por_enfermero_id' => $this->administrado_por_enfermero_id,
        ];
    }
}
