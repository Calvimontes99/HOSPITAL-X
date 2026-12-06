<?php

namespace App\Http\Resources\Inpatient;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BedAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'hospitalizacion_id' => $this->hospitalizacion_id,
            'cama' => [
                'id' => $this->cama?->getKey(),
                'codigo' => $this->cama?->codigo,
                'habitacion' => $this->cama?->habitacion?->codigo,
                'edificio' => $this->cama?->habitacion?->edificio,
                'piso' => $this->cama?->habitacion?->piso,
            ],
            'asignada_en' => $this->asignada_en,
            'asignada_por_user_id' => $this->asignada_por_user_id,
            'liberada_en' => $this->liberada_en,
            'liberada_por_user_id' => $this->liberada_por_user_id,
            'motivo_liberacion' => $this->motivo_liberacion,
            'activa' => $this->liberada_en === null,
        ];
    }
}
