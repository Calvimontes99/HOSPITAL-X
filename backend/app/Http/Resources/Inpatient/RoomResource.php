<?php

namespace App\Http\Resources\Inpatient;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'codigo' => $this->codigo,
            'nombre' => $this->nombre,
            'tipo' => $this->tipo,
            'estado' => $this->estado,
            'edificio' => $this->edificio,
            'piso' => $this->piso,
            'unidad' => [
                'id' => $this->departamento?->getKey(),
                'nombre' => $this->departamento?->nombre,
            ],
            'servicio' => [
                'id' => $this->servicio?->getKey(),
                'nombre' => $this->servicio?->nombre,
            ],
        ];
    }
}
