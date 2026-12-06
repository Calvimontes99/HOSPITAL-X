<?php

namespace App\Http\Resources\Admissions;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TurnResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'ficha_id' => $this->ficha_id,
            'cola_atencion_id' => $this->cola_atencion_id,
            'estado' => $this->estadoAtencion?->codigo,
            'numero_intento' => $this->numero_intento,
            'fecha' => $this->fecha?->toDateString(),
            'numero' => $this->numero,
            'prefijo' => $this->cola?->configuracion?->prefijo,
            'prioridad' => $this->prioridad,
            'ingresado_en' => $this->ingresado_en?->toIso8601String(),
            'iniciado_en' => $this->iniciado_en?->toIso8601String(),
            'finalizado_en' => $this->finalizado_en?->toIso8601String(),
            'llamados' => $this->whenLoaded('llamados', fn () => $this->llamados->map(fn ($call) => [
                'secuencia' => $call->secuencia,
                'resultado' => $call->resultado,
                'llamado_en' => $call->llamado_en?->toIso8601String(),
                'consultorio' => $call->consultorio?->nombre,
            ])),
        ];
    }
}
