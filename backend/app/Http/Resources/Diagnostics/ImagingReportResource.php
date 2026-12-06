<?php

namespace App\Http\Resources\Diagnostics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImagingReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'orden_imagen_id' => $this->orden_imagen_id,
            'hallazgos' => $this->hallazgos,
            'impresion_diagnostica' => $this->impresion_diagnostica,
            'estado' => $this->estado,
            'version' => $this->version,
            'enmienda_de_id' => $this->enmienda_de_id,
            'motivo_enmienda' => $this->motivo_enmienda,
            'radiologo_medico_id' => $this->radiologo_medico_id,
            'firmado_por_user_id' => $this->firmado_por_user_id,
            'redactado_por_personal_id' => $this->redactado_por_personal_id,
            'informado_en' => $this->informado_en,
            'firmado_en' => $this->firmado_en,
            'archivos' => DiagnosticFileResource::collection($this->whenLoaded('archivos')),
        ];
    }
}
