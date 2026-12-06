<?php

namespace App\Http\Resources\Diagnostics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LaboratoryResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'muestra_id' => $this->muestra_id,
            'analito' => $this->analito,
            'valor_numerico' => $this->valor_numerico,
            'valor_textual' => $this->valor_textual,
            'unidad' => $this->unidad,
            'referencia' => $this->referencia,
            'anormalidad' => $this->anormalidad,
            'estado' => $this->estado,
            'version' => $this->version,
            'enmienda_de_id' => $this->enmienda_de_id,
            'motivo_enmienda' => $this->motivo_enmienda,
            'registrado_por_user_id' => $this->registrado_por_user_id,
            'verificado_por_user_id' => $this->verificado_por_user_id,
            'resultado_en' => $this->resultado_en,
            'verificado_en' => $this->verificado_en,
            'comentario' => $this->comentario,
            'archivos' => DiagnosticFileResource::collection($this->whenLoaded('archivos')),
        ];
    }
}
