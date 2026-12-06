<?php

namespace App\Http\Resources\Inpatient;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HospitalizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'hospital_id' => $this->hospital_id,
            'episodio_clinico_id' => $this->episodio_clinico_id,
            'estado' => $this->estado,
            'admitido_en' => $this->admitido_en,
            'admitido_por_user_id' => $this->admitido_por_user_id,
            'servicio' => [
                'id' => $this->servicio?->getKey(),
                'nombre' => $this->servicio?->nombre,
            ],
            'paciente' => [
                'id' => $this->episodio?->paciente?->getKey(),
                'codigo_paciente' => $this->episodio?->paciente?->codigo_paciente,
                'nombres' => $this->episodio?->paciente?->nombres,
                'apellidos' => $this->episodio?->paciente?->apellidos,
                'estado_identidad' => $this->episodio?->paciente?->estado_identidad,
            ],
            'solicitud' => [
                'id' => $this->ingreso?->getKey(),
                'motivo' => $this->ingreso?->motivo,
                'indicacion' => $this->ingreso?->indicacion,
                'medico_solicitante_id' => $this->ingreso?->solicitado_por_medico_id,
                'solicitado_en' => $this->ingreso?->solicitado_en,
            ],
            'asignaciones_cama' => BedAssignmentResource::collection($this->whenLoaded('asignacionesCama')),
            'traslados' => TransferResource::collection($this->whenLoaded('traslados')),
            'historia_clinica_relacionada' => $this->when(
                $this->resource->relationLoaded('episodio')
                    && ($this->resource->episodio->relationLoaded('consultas')
                        || $this->resource->episodio->relationLoaded('registrosEnfermeria')),
                function (): array {
                    $episode = $this->episodio;

                    return [
                        'consultas' => $episode->relationLoaded('consultas')
                            ? $episode->consultas->map(fn ($consultation): array => [
                                'id' => $consultation->getKey(),
                                'estado' => $consultation->estado,
                                'iniciada_en' => $consultation->iniciada_en,
                                'notas_medicas' => $consultation->evoluciones->map(fn ($note): array => [
                                    'id' => $note->getKey(),
                                    'estado' => $note->estado,
                                    'contenido' => $note->contenido,
                                    'soap' => [
                                        'subjetivo' => $note->soap_subjetivo,
                                        'objetivo' => $note->soap_objetivo,
                                        'evaluacion' => $note->soap_evaluacion,
                                        'plan' => $note->soap_plan,
                                    ],
                                    'registrada_en' => $note->registrada_en,
                                ]),
                            ])
                            : [],
                        'notas_enfermeria' => $episode->relationLoaded('registrosEnfermeria')
                            ? $episode->registrosEnfermeria->map(fn ($record): array => [
                                'id' => $record->getKey(),
                                'tipo' => $record->tipo,
                                'nota' => $record->nota,
                                'registrado_en' => $record->registrado_en,
                            ])
                            : [],
                    ];
                }),
            'alta' => $this->alta === null ? null : [
                    'id' => $this->alta->getKey(),
                    'destino' => $this->alta->destino,
                    'instrucciones' => $this->alta->instrucciones,
                    'alta_en' => $this->alta->alta_en,
                    'responsable_medico_id' => $this->alta->responsable_medico_id,
                    'registrado_por_user_id' => $this->alta->registrado_por_user_id,
                ],
            'alta_en' => $this->alta_en,
        ];
    }
}
