<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClinicalNoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'consulta_medica_id' => $this->consulta_medica_id,
            'autor_user_id' => $this->autor_user_id,
            'estado' => $this->estado,
            'contenido' => $this->contenido,
            'soap' => [
                'subjetivo' => $this->soap_subjetivo,
                'objetivo' => $this->soap_objetivo,
                'evaluacion' => $this->soap_evaluacion,
                'plan' => $this->soap_plan,
            ],
            'enmienda_de_id' => $this->enmienda_de_id,
            'motivo_enmienda' => $this->motivo_enmienda,
            'registrada_en' => $this->registrada_en,
            'firmada_en' => $this->firmada_en,
        ];
    }
}
