<?php

namespace App\Http\Resources\Inpatient;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BedResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isOccupied = (int) ($this->asignaciones_activas_count ?? 0) > 0;
        $isAvailable = ! $isOccupied && $this->estado === 'disponible'
            && $this->habitacion?->estado === 'activa';

        return [
            'id' => $this->getKey(),
            'codigo' => $this->codigo,
            'estado' => $this->estado,
            'estado_operativo' => $isOccupied ? 'ocupada' : $this->estado,
            'disponible' => $isAvailable,
            'habitacion' => [
                'id' => $this->habitacion?->getKey(),
                'codigo' => $this->habitacion?->codigo,
                'nombre' => $this->habitacion?->nombre,
                'edificio' => $this->habitacion?->edificio,
                'piso' => $this->habitacion?->piso,
                'unidad' => $this->habitacion?->departamento?->nombre,
                'servicio' => $this->habitacion?->servicio?->nombre,
            ],
        ];
    }
}
