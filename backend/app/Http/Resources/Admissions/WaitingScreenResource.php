<?php

namespace App\Http\Resources\Admissions;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WaitingScreenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $latestCall = $this->llamados->last();

        return [
            'numero_ficha' => $this->ficha?->numero,
            'turno' => trim(($this->cola?->configuracion?->prefijo ?? '').(string) $this->numero),
            'estado' => $this->estadoAtencion?->codigo,
            'consultorio' => $latestCall?->consultorio?->nombre,
            'llamado_en' => $latestCall?->llamado_en?->toIso8601String(),
        ];
    }
}
