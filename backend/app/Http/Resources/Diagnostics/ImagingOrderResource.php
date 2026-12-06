<?php

namespace App\Http\Resources\Diagnostics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImagingOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $item = $this->itemOrden;
        $medicalOrder = $item?->orden;

        return [
            'id' => $this->getKey(),
            'orden_medica_item_id' => $this->orden_medica_item_id,
            'modalidad' => $this->modalidad,
            'region_anatomica' => $this->region_anatomica,
            'estado' => $this->estado,
            'recibida_en' => $this->recibida_en,
            'recibida_por_personal_id' => $this->recibida_por_personal_id,
            'programada_en' => $this->programada_en,
            'programada_por_personal_id' => $this->programada_por_personal_id,
            'realizada_en' => $this->realizada_en,
            'realizada_por_personal_id' => $this->realizada_por_personal_id,
            'completada_por_personal_id' => $this->completada_por_personal_id,
            'pacs_study_uid' => $this->pacs_study_uid,
            'estudio' => [
                'id' => $item?->estudio?->getKey(),
                'codigo' => $item?->estudio?->codigo,
                'nombre' => $item?->estudio?->nombre,
            ],
            'orden' => [
                'id' => $medicalOrder?->getKey(),
                'codigo' => $medicalOrder?->codigo_orden,
                'prioridad' => $medicalOrder?->prioridad,
                'episodio_clinico_id' => $medicalOrder?->episodio_clinico_id,
                'paciente_id' => $medicalOrder?->episodio?->paciente_id,
            ],
            'informes' => ImagingReportResource::collection($this->whenLoaded('resultados')),
        ];
    }
}
