<?php

namespace App\Http\Resources\Diagnostics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SampleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'codigo_barras' => $this->codigo_barras,
            'tipo_muestra' => $this->tipo_muestra,
            'estado' => $this->estado,
            'recolectada_en' => $this->recolectada_en,
            'recolectada_por_personal_id' => $this->recolectada_por_personal_id,
            'recibida_en' => $this->recibida_en,
            'recibida_por_personal_id' => $this->recibida_por_personal_id,
            'rechazada_en' => $this->rechazada_en,
            'procesada_por_personal_id' => $this->procesada_por_personal_id,
            'procesada_en' => $this->procesada_en,
            'rechazada_por_personal_id' => $this->rechazada_por_personal_id,
            'motivo_rechazo' => $this->motivo_rechazo,
        ];
    }
}
