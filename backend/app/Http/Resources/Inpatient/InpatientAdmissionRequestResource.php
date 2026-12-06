<?php

namespace App\Http\Resources\Inpatient;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InpatientAdmissionRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'hospital_id' => $this->hospital_id,
            'episodio_clinico_id' => $this->episodio_clinico_id,
            'paciente' => [
                'id' => $this->episodio?->paciente?->getKey(),
                'codigo_paciente' => $this->episodio?->paciente?->codigo_paciente,
                'nombres' => $this->episodio?->paciente?->nombres,
                'apellidos' => $this->episodio?->paciente?->apellidos,
                'estado_identidad' => $this->episodio?->paciente?->estado_identidad,
            ],
            'medico_solicitante_id' => $this->solicitado_por_medico_id,
            'servicio_solicitado' => [
                'id' => $this->servicioSolicitado?->getKey(),
                'nombre' => $this->servicioSolicitado?->nombre,
            ],
            'motivo' => $this->motivo,
            'indicacion' => $this->indicacion,
            'estado' => $this->estado,
            'motivo_decision' => $this->motivo_decision,
            'solicitado_en' => $this->solicitado_en,
            'solicitado_por_user_id' => $this->solicitado_por_user_id,
            'decidido_en' => $this->decidido_en,
            'decidido_por_user_id' => $this->decidido_por_user_id,
            'hospitalizacion_id' => $this->hospitalizacion?->getKey(),
        ];
    }
}
