<?php

namespace App\Http\Resources\Emergency;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmergencyEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'tipo' => $this->tipo,
            'estado_anterior' => $this->estado_anterior,
            'estado_nuevo' => $this->estado_nuevo,
            'servicio_origen' => $this->servicioOrigen?->nombre,
            'servicio_destino' => $this->servicioDestino?->nombre,
            'responsable_anterior_id' => $this->responsable_anterior_id,
            'responsable_nuevo_id' => $this->responsable_nuevo_id,
            'motivo' => $this->motivo,
            'detalles' => $this->detalles,
            'realizado_por_user_id' => $this->realizado_por_user_id,
            'ocurrido_en' => $this->ocurrido_en?->toIso8601String(),
        ];
    }
}
