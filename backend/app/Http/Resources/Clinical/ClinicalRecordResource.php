<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClinicalRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'paciente' => $this->resource['paciente'],
            'historia_clinica' => $this->resource['historia_clinica'],
            'antecedentes' => $this->resource['antecedentes']->map(fn ($item): array => [
                'id' => $item->getKey(),
                'tipo' => $item->tipo,
                'descripcion' => $item->descripcion,
                'fecha_inicio' => $item->fecha_inicio,
                'fecha_fin' => $item->fecha_fin,
                'verificado' => $item->verificado,
                'registrado_en' => $item->created_at,
            ]),
            'alergias' => $this->resource['alergias']->map(fn ($item): array => [
                'id' => $item->getKey(),
                'sustancia' => $item->sustancia,
                'reaccion' => $item->reaccion,
                'severidad' => $item->severidad,
                'estado' => $item->estado,
                'observaciones' => $item->observaciones,
                'registrado_en' => $item->created_at,
            ]),
            'episodios' => $this->resource['episodios']->map(fn ($episode): array => [
                'id' => $episode->getKey(),
                'tipo' => $episode->tipo,
                'estado' => $episode->estado,
                'iniciado_en' => $episode->iniciado_en,
                'consultas' => $episode->consultas->map(fn ($consultation): array => [
                    'id' => $consultation->getKey(),
                    'tipo' => $consultation->tipo,
                    'estado' => $consultation->estado,
                    'motivo_consulta' => $consultation->motivo_consulta,
                    'medico_id' => $consultation->medico_id,
                    'iniciada_en' => $consultation->iniciada_en,
                    'notas' => $consultation->evoluciones->map(fn ($note): array => [
                        'id' => $note->getKey(),
                        'estado' => $note->estado,
                        'contenido' => $note->contenido,
                        'soap' => [
                            'subjetivo' => $note->soap_subjetivo,
                            'objetivo' => $note->soap_objetivo,
                            'evaluacion' => $note->soap_evaluacion,
                            'plan' => $note->soap_plan,
                        ],
                        'autor_user_id' => $note->autor_user_id,
                        'registrada_en' => $note->registrada_en,
                        'firmada_en' => $note->firmada_en,
                        'enmienda_de_id' => $note->enmienda_de_id,
                        'motivo_enmienda' => $note->motivo_enmienda,
                    ]),
                    'diagnosticos' => $consultation->diagnosticos->map(fn ($diagnosis): array => [
                        'id' => $diagnosis->getKey(),
                        'codigo' => $diagnosis->catalogo?->codigo,
                        'descripcion' => $diagnosis->catalogo?->descripcion,
                        'es_principal' => $diagnosis->es_principal,
                        'certeza' => $diagnosis->certeza,
                        'registrado_en' => $diagnosis->registrado_en,
                    ]),
                    'ordenes' => $consultation->ordenes->map(fn ($order): array => [
                        'id' => $order->getKey(),
                        'codigo_orden' => $order->codigo_orden,
                        'estado' => $order->estado,
                        'prioridad' => $order->prioridad,
                        'indicaciones' => $order->indicaciones,
                        'ordenada_en' => $order->ordenada_en,
                        'estudios' => $order->items->map(fn ($item): array => [
                            'id' => $item->getKey(),
                            'nombre' => $item->estudio?->nombre,
                            'tipo' => $item->estudio?->tipo,
                            'estado' => $item->estado,
                        ]),
                        'resultados_diagnosticos' => $order->items->map(fn ($item): array => [
                            'estudio' => [
                                'id' => $item->estudio?->getKey(),
                                'codigo' => $item->estudio?->codigo,
                                'nombre' => $item->estudio?->nombre,
                                'tipo' => $item->estudio?->tipo,
                            ],
                            'laboratorio' => $this->laboratoryResults($item),
                            'imagen' => $this->imagingResults($item),
                        ]),
                    ]),
                    'recetas' => $consultation->recetas->map(fn ($prescription): array => [
                        'id' => $prescription->getKey(),
                        'estado' => $prescription->estado,
                        'indicaciones_generales' => $prescription->indicaciones_generales,
                        'emitida_en' => $prescription->emitida_en,
                        'medicamentos' => $prescription->items->map(fn ($item): array => [
                            'medicamento' => $item->presentacion?->medicamento?->nombre_generico,
                            'dosis' => $item->dosis,
                            'unidad_dosis' => $item->unidad_dosis,
                            'via_administracion' => $item->via_administracion,
                            'frecuencia' => $item->frecuencia,
                            'duracion_dias' => $item->duracion_dias,
                            'cantidad_prescrita' => $item->cantidad_prescrita,
                        ]),
                    ]),
                ]),
                'triajes' => $episode->triajes->map(fn ($triage): array => [
                    'id' => $triage->getKey(),
                    'nivel_prioridad' => $triage->nivel_prioridad,
                    'estado' => $triage->estado,
                    'evaluado_en' => $triage->evaluado_en,
                    'signos_vitales' => $triage->signosVitales->map(fn ($sign): array => [
                        'tipo' => $sign->tipo,
                        'valor' => $sign->valor,
                        'unidad' => $sign->unidad,
                        'medido_en' => $sign->medido_en,
                    ]),
                ]),
                'notas_enfermeria' => $episode->registrosEnfermeria->map(fn ($record): array => [
                    'id' => $record->getKey(),
                    'tipo' => $record->tipo,
                    'nota' => $record->nota,
                    'registrado_en' => $record->registrado_en,
                ]),
            ]),
        ];
    }

    private function laboratoryResults($item): ?array
    {
        $laboratoryOrder = $item->ordenLaboratorio;
        if ($laboratoryOrder === null) {
            return null;
        }

        $verified = $laboratoryOrder->resultados
            ->filter(fn ($result): bool => $result->estado->value === 'verificado')
            ->groupBy(fn ($result): string => $result->muestra_id.':'.$result->analito)
            ->map(fn ($versions) => $versions->sortByDesc('version')->first())
            ->values()
            ->map(fn ($result): array => [
                'id' => $result->getKey(),
                'muestra_id' => $result->muestra_id,
                'analito' => $result->analito,
                'valor_numerico' => $result->valor_numerico,
                'valor_textual' => $result->valor_textual,
                'unidad' => $result->unidad,
                'referencia' => $result->referencia,
                'anormalidad' => $result->anormalidad,
                'version' => $result->version,
                'resultado_en' => $result->resultado_en,
                'archivos' => $result->archivos->map(fn ($file): array => [
                    'id' => $file->getKey(),
                    'mime_type' => $file->mime_type,
                    'tamano_bytes' => $file->tamano_bytes,
                    'descarga' => route('diagnostics.files.download', [
                        'hospital' => $file->hospital_id,
                        'file' => $file->getKey(),
                    ]),
                ]),
            ]);

        return [
            'orden_id' => $laboratoryOrder->getKey(),
            'estado' => $laboratoryOrder->estado,
            'resultados_verificados' => $verified,
        ];
    }

    private function imagingResults($item): ?array
    {
        $imagingOrder = $item->ordenImagen;
        if ($imagingOrder === null) {
            return null;
        }

        $signed = $imagingOrder->resultados
            ->filter(fn ($report): bool => $report->estado->value === 'firmado')
            ->sortByDesc('version')
            ->first();

        return [
            'orden_id' => $imagingOrder->getKey(),
            'modalidad' => $imagingOrder->modalidad,
            'region_anatomica' => $imagingOrder->region_anatomica,
            'estado' => $imagingOrder->estado,
            'programada_en' => $imagingOrder->programada_en,
            'realizada_en' => $imagingOrder->realizada_en,
            'pacs_study_uid' => $imagingOrder->pacs_study_uid,
            'informe_firmado' => $signed === null ? null : [
                'id' => $signed->getKey(),
                'hallazgos' => $signed->hallazgos,
                'impresion_diagnostica' => $signed->impresion_diagnostica,
                'version' => $signed->version,
                'firmado_en' => $signed->firmado_en,
                'archivos' => $signed->archivos->map(fn ($file): array => [
                    'id' => $file->getKey(),
                    'mime_type' => $file->mime_type,
                    'tamano_bytes' => $file->tamano_bytes,
                    'descarga' => route('diagnostics.files.download', [
                        'hospital' => $file->hospital_id,
                        'file' => $file->getKey(),
                    ]),
                ]),
            ],
        ];
    }
}
