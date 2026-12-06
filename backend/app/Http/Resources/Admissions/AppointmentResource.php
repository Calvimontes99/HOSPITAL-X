<?php

namespace App\Http\Resources\Admissions;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'hospital_id' => $this->hospital_id,
            'paciente' => $this->whenLoaded('paciente', fn () => [
                'id' => $this->paciente->getKey(),
                'codigo' => $this->paciente->codigo_paciente,
                'nombres' => $this->paciente->nombres,
                'apellidos' => $this->paciente->apellidos,
            ]),
            'medico' => $this->whenLoaded('medico', fn () => [
                'id' => $this->medico?->getKey(),
                'nombre' => trim(($this->medico?->personal?->nombres ?? '').' '.($this->medico?->personal?->apellidos ?? '')),
            ]),
            'especialidad' => $this->whenLoaded('especialidad', fn () => $this->especialidad?->only(['id', 'nombre'])),
            'servicio' => $this->whenLoaded('servicio', fn () => $this->servicio?->only(['id', 'nombre'])),
            'horario_atencion_id' => $this->horario_atencion_id,
            'consultorio' => $this->whenLoaded('horario', fn () => $this->horario?->asignacionConsultorio?->consultorio?->nombre),
            'inicia_en' => $this->inicia_en?->toIso8601String(),
            'termina_en' => $this->termina_en?->toIso8601String(),
            'estado' => $this->estado?->value,
            'motivo' => $this->motivo,
            'motivo_cancelacion' => $this->motivo_cancelacion,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
