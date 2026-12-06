<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NursingRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'episodio_clinico_id' => $this->episodio_clinico_id,
            'tipo' => $this->tipo,
            'nota' => $this->nota,
            'registrado_en' => $this->registrado_en?->toIso8601String(),
            'enfermero_id' => $this->enfermero_id,
            'profesional' => $this->enfermero?->personal === null ? null : [
                'nombres' => $this->enfermero->personal->nombres,
                'apellidos' => $this->enfermero->personal->apellidos,
            ],
            'valoracion' => $this->whenLoaded('valoracion', function (): ?array {
                if ($this->valoracion === null) {
                    return null;
                }

                return [
                    'nivel_consciencia' => $this->valoracion->nivel_consciencia,
                    'riesgo_caida' => $this->valoracion->riesgo_caida,
                    'movilidad' => $this->valoracion->movilidad,
                    'evaluacion_piel' => $this->valoracion->evaluacion_piel,
                    'observaciones' => $this->valoracion->observaciones,
                    'signos_vitales' => VitalSignResource::collection($this->valoracion->signosVitales),
                ];
            }),
            'procedimientos' => ProcedureNursingResource::collection($this->whenLoaded('procedimientos')),
            'administraciones_medicamentos' => MedicationAdministrationResource::collection(
                $this->whenLoaded('administracionesMedicamentos'),
            ),
        ];
    }
}
