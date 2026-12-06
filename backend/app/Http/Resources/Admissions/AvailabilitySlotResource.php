<?php

namespace App\Http\Resources\Admissions;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AvailabilitySlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'horario_atencion_id' => $this['horario_atencion_id'],
            'medico_id' => $this['medico_id'],
            'especialidad_id' => $this['especialidad_id'],
            'servicio_hospitalario_id' => $this['servicio_hospitalario_id'],
            'medico' => $this['medico'],
            'especialidad' => $this['especialidad'],
            'servicio' => $this['servicio'],
            'consultorio' => $this['consultorio'],
            'inicia_en' => $this['inicia_en'],
            'termina_en' => $this['termina_en'],
            'capacidad_disponible' => $this['capacidad_disponible'],
        ];
    }
}
