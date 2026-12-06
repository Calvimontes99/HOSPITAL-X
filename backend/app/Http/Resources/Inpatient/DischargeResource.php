<?php

namespace App\Http\Resources\Inpatient;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DischargeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'hospitalizacion_id' => $this->hospitalizacion_id,
            'responsable_medico_id' => $this->responsable_medico_id,
            'registrado_por_user_id' => $this->registrado_por_user_id,
            'destino' => $this->destino,
            'instrucciones' => $this->instrucciones,
            'alta_en' => $this->alta_en,
            'hospitalizacion_estado' => $this->hospitalizacion?->estado,
        ];
    }
}
