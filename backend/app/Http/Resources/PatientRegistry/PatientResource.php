<?php

namespace App\Http\Resources\PatientRegistry;

use App\Domain\PatientRegistry\Enums\PacienteEstado;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PatientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'codigo_paciente' => $this->codigo_paciente,
            'nombres' => $this->nombres,
            'apellidos' => $this->apellidos,
            'segundo_apellido' => $this->segundo_apellido,
            'fecha_nacimiento' => $this->fecha_nacimiento?->format('Y-m-d'),
            'sexo' => $this->sexo,
            'genero' => $this->genero,
            'nacionalidad' => $this->nacionalidad,
            'estado_identidad' => $this->estado_identidad,
            'estado' => $this->estado instanceof PacienteEstado ? $this->estado->value : $this->estado,
            'documentos' => $this->whenLoaded('documentos', function (): array {
                return $this->documentos->map(function ($document): array {
                    $normalized = (string) $document->numero_normalizado;
                    $maskedNumber = strlen($normalized) > 2
                        ? str_repeat('*', strlen($normalized) - 2).substr($normalized, -2)
                        : str_repeat('*', strlen($normalized));

                    return [
                        'tipo_documento' => $document->tipo_documento,
                        'pais_emisor' => $document->pais_emisor,
                        'numero_enmascarado' => $maskedNumber,
                        'tiene_complemento' => $document->complemento_normalizado !== '',
                        'es_principal' => $document->es_principal,
                        'verificado' => $document->verificado_en !== null,
                    ];
                })->all();
            }),
        ];
    }
}
