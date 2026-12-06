<?php

namespace App\Http\Resources\Emergency;

use App\Http\Resources\PatientRegistry\PatientResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmergencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'episodio_clinico_id' => $this->episodio_clinico_id,
            'paciente' => $this->whenLoaded('episodio', fn () => new PatientResource($this->episodio->paciente)),
            'identidad_temporal' => $this->whenLoaded('identificacionTemporal', fn () => $this->identificacionTemporal === null
                ? null
                : [
                    'codigo_temporal' => $this->identificacionTemporal->codigo_temporal,
                    'estado' => $this->identificacionTemporal->estado,
                ]),
            'modo_llegada' => $this->modo_llegada,
            'procedencia' => $this->procedencia,
            'estado' => $this->estado?->value,
            'llegada_en' => $this->llegada_en?->toIso8601String(),
            'servicio_responsable' => $this->servicioResponsable === null ? null : [
                'id' => $this->servicioResponsable->getKey(),
                'codigo' => $this->servicioResponsable->codigo,
                'nombre' => $this->servicioResponsable->nombre,
            ],
            'responsable' => $this->responsable === null ? null : [
                'id' => $this->responsable->getKey(),
                'nombres' => $this->responsable->nombres,
                'apellidos' => $this->responsable->apellidos,
            ],
            'evaluaciones' => EmergencyEvaluationResource::collection($this->whenLoaded('evaluaciones')),
            'eventos' => EmergencyEventResource::collection($this->whenLoaded('eventos')),
        ];
    }
}
