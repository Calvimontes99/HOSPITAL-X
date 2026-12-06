<?php

namespace App\Http\Resources\Admissions;

use App\Http\Resources\PatientRegistry\PatientResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdmissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'episodio_id' => $this->getKey(),
            'hospital_id' => $this->hospital_id,
            'codigo_episodio' => $this->codigo_episodio,
            'tipo' => $this->tipo,
            'estado' => $this->estado?->value,
            'motivo_ingreso' => $this->motivo_ingreso,
            'iniciado_en' => $this->iniciado_en?->toIso8601String(),
            'emergencia_ingreso_id' => $this->whenLoaded('emergencia', fn () => $this->emergencia?->getKey()),
            'paciente' => $this->whenLoaded('paciente', fn () => new PatientResource($this->paciente)),
            'ficha' => $this->whenLoaded('ficha', fn () => $this->ficha === null ? null : [
                'id' => $this->ficha->getKey(),
                'numero' => $this->ficha->numero,
                'fecha_emision' => $this->ficha->fecha_emision?->toDateString(),
                'estado' => $this->ficha->estado?->value,
                'turnos' => TurnResource::collection($this->ficha->turnos),
            ]),
        ];
    }
}
