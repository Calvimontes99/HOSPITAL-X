<?php

namespace App\Http\Resources\Inpatient;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'hospitalizacion_id' => $this->hospitalizacion_id,
            'estado' => $this->estado,
            'motivo' => $this->motivo,
            'origen' => [
                'asignacion_id' => $this->asignacionOrigen?->getKey(),
                'cama_id' => $this->asignacionOrigen?->cama_id,
                'cama' => $this->asignacionOrigen?->cama?->codigo,
                'habitacion' => $this->asignacionOrigen?->cama?->habitacion?->codigo,
            ],
            'destino' => [
                'cama_id' => $this->camaDestino?->getKey(),
                'cama' => $this->camaDestino?->codigo,
                'habitacion' => $this->camaDestino?->habitacion?->codigo,
                'edificio' => $this->camaDestino?->habitacion?->edificio,
                'piso' => $this->camaDestino?->habitacion?->piso,
            ],
            'solicitado_en' => $this->solicitado_en,
            'solicitado_por_user_id' => $this->solicitado_por_user_id,
            'aceptado_en' => $this->aceptado_en,
            'aceptado_por_user_id' => $this->aceptado_por_user_id,
            'completado_en' => $this->completado_en,
        ];
    }
}
