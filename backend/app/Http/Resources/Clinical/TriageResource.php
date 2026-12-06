<?php

namespace App\Http\Resources\Clinical;

use App\Http\Resources\PatientRegistry\PatientResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TriageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $priority = $this->protocolo?->niveles
            ?->firstWhere('nivel_prioridad', (int) $this->nivel_prioridad);

        return [
            'id' => $this->getKey(),
            'episodio_clinico_id' => $this->episodio_clinico_id,
            'paciente' => $this->whenLoaded('episodio', fn () => new PatientResource($this->episodio->paciente)),
            'protocolo' => $this->protocolo === null ? null : [
                'id' => $this->protocolo->getKey(),
                'codigo' => $this->protocolo->codigo,
                'version' => $this->protocolo->version,
            ],
            'nivel_prioridad' => $this->nivel_prioridad,
            'prioridad_codigo' => $priority?->codigo,
            'prioridad_nombre' => $priority?->nombre,
            'motivo_consulta' => $this->motivo_consulta,
            'evaluacion' => $this->evaluacion,
            'estado' => $this->estado?->value,
            'enfermero_id' => $this->enfermero_id,
            'profesional' => $this->enfermero?->personal === null ? null : [
                'nombres' => $this->enfermero->personal->nombres,
                'apellidos' => $this->enfermero->personal->apellidos,
            ],
            'registrado_por_user_id' => $this->registrado_por_user_id,
            'signos_vitales' => VitalSignResource::collection($this->whenLoaded('signosVitales')),
            'creado_en' => $this->created_at?->toIso8601String(),
            'evaluado_en' => $this->evaluado_en?->toIso8601String(),
        ];
    }
}
