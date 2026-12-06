<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Clinical\Models\Diagnostico;
use App\Domain\Clinical\Models\EvolucionMedica;
use App\Domain\Diagnostics\Models\CatalogoEstudio;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Diagnostics\Models\OrdenMedicaItem;
use App\Domain\PatientRegistry\Models\Alergia;
use App\Domain\PatientRegistry\Models\AntecedenteMedico;
use App\Domain\PatientRegistry\Models\CatalogoDiagnostico;
use App\Domain\PatientRegistry\Models\HistoriaClinica;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use App\Domain\Pharmacy\Models\Receta;
use App\Domain\Pharmacy\Models\RecetaItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ElectronicHealthRecordService
{
    public function __construct(
        private readonly ClinicalAuditService $audit,
        private readonly ClinicalStaffResolver $staff,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function patientRecord(int $hospitalId, int $patientId, User $actor, ?string $accessReason = null): array
    {
        $familyIds = $this->patientFamilyIds($patientId);
        $episodes = EpisodioClinico::query()
            ->forHospital($hospitalId)
            ->whereIn('paciente_id', $familyIds)
            ->with([
                'consultas.medico.personal',
                'consultas.evoluciones.autor',
                'consultas.evoluciones.enmiendas',
                'consultas.diagnosticos.catalogo',
                'consultas.ordenes.items.estudio',
                'consultas.ordenes.items.ordenLaboratorio.muestras',
                'consultas.ordenes.items.ordenLaboratorio.resultados.archivos',
                'consultas.ordenes.items.ordenImagen.resultados.archivos',
                'consultas.recetas.items.presentacion',
                'consultas.recetas.items.presentacion.medicamento',
                'triajes.signosVitales',
                'registrosEnfermeria.valoracion',
            ])
            ->orderByDesc('iniciado_en')
            ->get();

        $accessEpisode = $episodes->first();
        if ($accessEpisode === null) {
            throw (new ClinicalWorkflowException(
                'clinical_record_not_found',
                'No existe un expediente accesible para este paciente en la sede.',
            ));
        }

        $patient = Paciente::query()->findOrFail($familyIds[0]);
        $history = $this->historyFor($patient);
        if ($history->wasRecentlyCreated) {
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_record_created', $history, null, [
                'paciente_id' => $patient->getKey(),
            ]);
        }
        $histories = HistoriaClinica::query()->whereIn('paciente_id', $familyIds)->get();
        $historyIds = $histories->modelKeys();

        $this->audit->recordPatientAccess(
            $hospitalId,
            $accessEpisode,
            $actor,
            'historia_clinica',
            $history->getKey(),
            'lectura',
            $accessReason,
        );

        return [
            'paciente' => [
                'id' => $patient->getKey(),
                'codigo_paciente' => $patient->codigo_paciente,
                'nombres' => $patient->nombres,
                'apellidos' => $patient->apellidos,
                'estado_identidad' => $patient->estado_identidad,
            ],
            'historia_clinica' => [
                'id' => $history->getKey(),
                'numero_historia' => $history->numero_historia,
                'estado' => $history->estado,
                'abierta_en' => $history->abierta_en,
            ],
            'antecedentes' => AntecedenteMedico::query()->whereIn('historia_clinica_id', $historyIds)
                ->where('hospital_id', $hospitalId)->orderByDesc('created_at')->get(),
            'alergias' => Alergia::query()->whereIn('historia_clinica_id', $historyIds)
                ->where('hospital_id', $hospitalId)->orderByDesc('created_at')->get(),
            'episodios' => $episodes,
        ];
    }

    public function addAntecedent(int $hospitalId, int $patientId, array $data, User $actor): AntecedenteMedico
    {
        return DB::transaction(function () use ($hospitalId, $patientId, $data, $actor): AntecedenteMedico {
            $patient = Paciente::query()->findOrFail($this->canonicalPatientId($patientId));
            $episode = $this->patientEpisode($hospitalId, $patientId);
            $history = $this->historyFor($patient);
            if ($history->wasRecentlyCreated) {
                $this->audit->recordOperation($hospitalId, $actor, 'clinical_record_created', $history, null, [
                    'paciente_id' => $patient->getKey(),
                ]);
            }

            $antecedent = new AntecedenteMedico;
            $antecedent->forceFill([
                'historia_clinica_id' => $history->getKey(),
                'hospital_id' => $hospitalId,
                'registrado_por_user_id' => $actor->getKey(),
                'tipo' => $data['tipo'],
                'descripcion' => $data['descripcion'],
                'fecha_inicio' => $data['fecha_inicio'] ?? null,
                'fecha_fin' => $data['fecha_fin'] ?? null,
                'verificado' => false,
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_antecedent_created', $antecedent, null, [
                'historia_clinica_id' => $history->getKey(),
                'tipo' => $antecedent->tipo,
            ]);
            $this->audit->recordPatientAccess($hospitalId, $episode, $actor, 'antecedente_medico', $antecedent->getKey(), 'creacion');

            return $antecedent;
        });
    }

    public function addAllergy(int $hospitalId, int $patientId, array $data, User $actor): Alergia
    {
        return DB::transaction(function () use ($hospitalId, $patientId, $data, $actor): Alergia {
            $patient = Paciente::query()->findOrFail($this->canonicalPatientId($patientId));
            $episode = $this->patientEpisode($hospitalId, $patientId);
            $history = $this->historyFor($patient);
            if ($history->wasRecentlyCreated) {
                $this->audit->recordOperation($hospitalId, $actor, 'clinical_record_created', $history, null, [
                    'paciente_id' => $patient->getKey(),
                ]);
            }

            $allergy = new Alergia;
            $allergy->forceFill([
                'historia_clinica_id' => $history->getKey(),
                'hospital_id' => $hospitalId,
                'registrado_por_user_id' => $actor->getKey(),
                'sustancia' => $data['sustancia'],
                'reaccion' => $data['reaccion'] ?? null,
                'severidad' => $data['severidad'] ?? 'desconocida',
                'estado' => 'activa',
                'observaciones' => $data['observaciones'] ?? null,
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_allergy_created', $allergy, null, [
                'historia_clinica_id' => $history->getKey(),
                'estado' => $allergy->estado,
            ]);
            $this->audit->recordPatientAccess($hospitalId, $episode, $actor, 'alergia', $allergy->getKey(), 'creacion');

            return $allergy;
        });
    }

    public function createConsultation(int $hospitalId, int $episodeId, array $data, User $actor): ConsultaMedica
    {
        return DB::transaction(function () use ($hospitalId, $episodeId, $data, $actor): ConsultaMedica {
            $episode = EpisodioClinico::query()->forHospital($hospitalId)->lockForUpdate()->findOrFail($episodeId);
            $doctor = $this->staff->doctor($hospitalId, $actor);
            ServicioHospitalario::query()->forHospital($hospitalId)->whereKey($data['servicio_hospitalario_id'])->firstOrFail();
            if (isset($data['especialidad_id'])) {
                $hasCurrentSpecialty = DB::table('medico_especialidades')
                    ->where('hospital_id', $hospitalId)
                    ->where('medico_id', $doctor->getKey())
                    ->where('especialidad_id', $data['especialidad_id'])
                    ->where(fn ($query) => $query->whereNull('vigente_desde')->orWhereDate('vigente_desde', '<=', today()))
                    ->where(fn ($query) => $query->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', today()))
                    ->exists();
                if (! $hasCurrentSpecialty) {
                    throw new ClinicalWorkflowException(
                        'doctor_specialty_not_assigned',
                        'La especialidad no está asignada actualmente al médico en esta sede.',
                    );
                }
            }

            $consultation = new ConsultaMedica;
            $consultation->forceFill([
                'hospital_id' => $hospitalId,
                'episodio_clinico_id' => $episode->getKey(),
                'medico_id' => $doctor->getKey(),
                'especialidad_id' => $data['especialidad_id'] ?? null,
                'servicio_hospitalario_id' => $data['servicio_hospitalario_id'],
                'tipo' => $data['tipo'] ?? 'consulta',
                'estado' => 'en_curso',
                'motivo_consulta' => $data['motivo_consulta'] ?? null,
                'iniciada_en' => now(),
            ])->save();

            $this->audit->recordOperation($hospitalId, $actor, 'clinical_consultation_created', $consultation, null, [
                'episodio_clinico_id' => $episode->getKey(),
                'medico_id' => $doctor->getKey(),
            ]);
            $this->audit->recordPatientAccess($hospitalId, $episode, $actor, 'consulta_medica', $consultation->getKey(), 'creacion');

            return $consultation->load('medico.personal', 'especialidad', 'servicio');
        });
    }

    public function saveDraftNote(int $hospitalId, int $consultationId, array $data, User $actor): EvolucionMedica
    {
        return DB::transaction(function () use ($hospitalId, $consultationId, $data, $actor): EvolucionMedica {
            $consultation = $this->doctorConsultation($hospitalId, $consultationId, $actor);
            $note = new EvolucionMedica;
            $note->forceFill([
                'hospital_id' => $hospitalId,
                'consulta_medica_id' => $consultation->getKey(),
                'autor_user_id' => $actor->getKey(),
                'contenido' => $data['contenido'] ?? null,
                'soap_subjetivo' => $data['soap_subjetivo'],
                'soap_objetivo' => $data['soap_objetivo'],
                'soap_evaluacion' => $data['soap_evaluacion'],
                'soap_plan' => $data['soap_plan'],
                'estado' => 'borrador',
                'registrada_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_note_draft_created', $note, null, [
                'consulta_medica_id' => $consultation->getKey(),
                'estado' => 'borrador',
            ]);
            $this->audit->recordPatientAccess($hospitalId, $consultation->episodio, $actor, 'evolucion_medica', $note->getKey(), 'creacion');

            return $note;
        });
    }

    public function updateDraftNote(int $hospitalId, int $noteId, array $data, User $actor): EvolucionMedica
    {
        return DB::transaction(function () use ($hospitalId, $noteId, $data, $actor): EvolucionMedica {
            $note = EvolucionMedica::query()->forHospital($hospitalId)->lockForUpdate()->findOrFail($noteId);
            $consultation = $this->doctorConsultation($hospitalId, $note->consulta_medica_id, $actor);
            if ($note->estado !== 'borrador') {
                throw new ClinicalWorkflowException('clinical_note_not_draft', 'Solo se pueden modificar notas en borrador.');
            }

            $note->forceFill([
                'contenido' => $data['contenido'] ?? null,
                'soap_subjetivo' => $data['soap_subjetivo'],
                'soap_objetivo' => $data['soap_objetivo'],
                'soap_evaluacion' => $data['soap_evaluacion'],
                'soap_plan' => $data['soap_plan'],
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_note_draft_updated', $note, null, [
                'consulta_medica_id' => $consultation->getKey(),
                'estado' => 'borrador',
            ]);
            $this->audit->recordPatientAccess($hospitalId, $consultation->episodio, $actor, 'evolucion_medica', $note->getKey(), 'actualizacion');

            return $note->fresh();
        });
    }

    public function completeConsultation(int $hospitalId, int $consultationId, User $actor): ConsultaMedica
    {
        return DB::transaction(function () use ($hospitalId, $consultationId, $actor): ConsultaMedica {
            $consultation = $this->doctorConsultation($hospitalId, $consultationId, $actor);
            $consultation = ConsultaMedica::query()->forHospital($hospitalId)->lockForUpdate()->findOrFail($consultationId);
            if ($consultation->estado->value !== 'en_curso') {
                throw new ClinicalWorkflowException('clinical_consultation_not_open', 'Solo se pueden cerrar consultas en curso.');
            }
            if (EvolucionMedica::query()->forHospital($hospitalId)
                ->where('consulta_medica_id', $consultationId)
                ->where('estado', 'borrador')->exists()) {
                throw new ClinicalWorkflowException('clinical_note_drafts_pending', 'Firme o descarte las notas en borrador antes de cerrar la consulta.');
            }

            $consultation->forceFill([
                'estado' => 'completada',
                'finalizada_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_consultation_completed', $consultation, [
                'estado' => 'en_curso',
            ], [
                'estado' => 'completada',
            ]);
            $this->audit->recordPatientAccess($hospitalId, $consultation->episodio, $actor, 'consulta_medica', $consultation->getKey(), 'actualizacion');

            return $consultation;
        });
    }

    public function signNote(int $hospitalId, int $noteId, User $actor): EvolucionMedica
    {
        return DB::transaction(function () use ($hospitalId, $noteId, $actor): EvolucionMedica {
            $note = EvolucionMedica::query()->forHospital($hospitalId)->lockForUpdate()->findOrFail($noteId);
            $consultation = $this->doctorConsultation($hospitalId, $note->consulta_medica_id, $actor);
            if ($note->estado !== 'borrador') {
                throw new ClinicalWorkflowException('clinical_note_not_draft', 'Solo se pueden firmar notas en borrador.');
            }

            $before = ['estado' => $note->estado];
            $note->estado = 'firmada';
            $note->firmada_en = now();
            $note->save();
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_note_signed', $note, $before, ['estado' => 'firmada']);
            $this->audit->recordPatientAccess($hospitalId, $consultation->episodio, $actor, 'evolucion_medica', $note->getKey(), 'actualizacion');

            return $note->fresh();
        });
    }

    public function consultationNotes(int $hospitalId, int $consultationId, User $actor): Collection
    {
        $consultation = ConsultaMedica::query()->forHospital($hospitalId)
            ->with('episodio')->findOrFail($consultationId);
        $notes = EvolucionMedica::query()->forHospital($hospitalId)
            ->where('consulta_medica_id', $consultation->getKey())
            ->with(['autor', 'enmiendaDe', 'enmiendas'])
            ->orderBy('registrada_en')
            ->orderBy('id')
            ->get();
        $this->audit->recordPatientAccess(
            $hospitalId,
            $consultation->episodio,
            $actor,
            'evolucion_medica',
            $consultation->getKey(),
            'lectura',
        );

        return $notes;
    }

    public function amendNote(int $hospitalId, int $noteId, array $data, User $actor): EvolucionMedica
    {
        return DB::transaction(function () use ($hospitalId, $noteId, $data, $actor): EvolucionMedica {
            $original = EvolucionMedica::query()->forHospital($hospitalId)->lockForUpdate()->findOrFail($noteId);
            $consultation = $this->doctorConsultation($hospitalId, $original->consulta_medica_id, $actor);
            if ($original->estado !== 'firmada') {
                throw new ClinicalWorkflowException('clinical_note_not_signed', 'Solo una nota firmada puede recibir una adenda.');
            }

            $amendment = new EvolucionMedica;
            $amendment->forceFill([
                'hospital_id' => $hospitalId,
                'consulta_medica_id' => $consultation->getKey(),
                'autor_user_id' => $actor->getKey(),
                'enmienda_de_id' => $original->getKey(),
                'contenido' => $data['contenido'],
                'soap_subjetivo' => $data['soap_subjetivo'] ?? null,
                'soap_objetivo' => $data['soap_objetivo'] ?? null,
                'soap_evaluacion' => $data['soap_evaluacion'] ?? null,
                'soap_plan' => $data['soap_plan'] ?? null,
                'motivo_enmienda' => $data['motivo'],
                'estado' => 'enmienda',
                'firmada_en' => now(),
                'registrada_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_note_amended', $amendment, null, [
                'enmienda_de_id' => $original->getKey(),
                'motivo_enmienda' => $data['motivo'],
            ]);
            $this->audit->recordPatientAccess($hospitalId, $consultation->episodio, $actor, 'evolucion_medica', $amendment->getKey(), 'creacion');

            return $amendment;
        });
    }

    public function addDiagnosis(int $hospitalId, int $consultationId, array $data, User $actor): Diagnostico
    {
        return DB::transaction(function () use ($hospitalId, $consultationId, $data, $actor): Diagnostico {
            $consultation = $this->doctorConsultation($hospitalId, $consultationId, $actor);
            $episode = EpisodioClinico::query()->forHospital($hospitalId)->lockForUpdate()->findOrFail($consultation->episodio_clinico_id);
            CatalogoDiagnostico::query()->whereKey($data['catalogo_diagnostico_id'])
                ->where('activo', true)->firstOrFail();
            if (($data['es_principal'] ?? false) && Diagnostico::query()
                ->where('episodio_clinico_id', $episode->getKey())
                ->where('consulta_medica_id', $consultation->getKey())
                ->where('es_principal', true)->exists()) {
                throw new ClinicalWorkflowException('primary_diagnosis_exists', 'Esta consulta ya tiene un diagnóstico principal.');
            }

            $diagnosis = new Diagnostico;
            $diagnosis->forceFill([
                'hospital_id' => $hospitalId,
                'episodio_clinico_id' => $episode->getKey(),
                'consulta_medica_id' => $consultation->getKey(),
                'catalogo_diagnostico_id' => $data['catalogo_diagnostico_id'],
                'registrado_por_user_id' => $actor->getKey(),
                'es_principal' => $data['es_principal'] ?? false,
                'certeza' => $data['certeza'] ?? 'presuntivo',
                'observaciones' => $data['observaciones'] ?? null,
                'registrado_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_diagnosis_created', $diagnosis, null, [
                'consulta_medica_id' => $consultation->getKey(),
                'catalogo_diagnostico_id' => $diagnosis->catalogo_diagnostico_id,
                'es_principal' => $diagnosis->es_principal,
            ]);
            $this->audit->recordPatientAccess($hospitalId, $episode, $actor, 'diagnostico', $diagnosis->getKey(), 'creacion');

            return $diagnosis->load('catalogo');
        });
    }

    public function createOrder(int $hospitalId, int $consultationId, array $data, User $actor): OrdenMedica
    {
        return DB::transaction(function () use ($hospitalId, $consultationId, $data, $actor): OrdenMedica {
            $consultation = $this->doctorConsultation($hospitalId, $consultationId, $actor);
            $studies = CatalogoEstudio::query()->whereIn('id', array_column($data['items'], 'estudio_id'))
                ->where('activo', true)->get()->keyBy('id');
            if ($studies->count() !== count($data['items'])) {
                throw new ClinicalWorkflowException('diagnostic_catalog_entry_unavailable', 'Uno o más estudios no existen o están inactivos.');
            }

            $order = new OrdenMedica;
            $order->forceFill([
                'hospital_id' => $hospitalId,
                'episodio_clinico_id' => $consultation->episodio_clinico_id,
                'consulta_medica_id' => $consultation->getKey(),
                'medico_ordenante_id' => $consultation->medico_id,
                'codigo_orden' => 'ORD-'.Str::upper(Str::ulid()),
                'prioridad' => $data['prioridad'] ?? 'rutina',
                'estado' => 'ordenada',
                'ordenada_en' => now(),
                'indicaciones' => $data['indicaciones'] ?? null,
            ])->save();
            foreach ($data['items'] as $item) {
                (new OrdenMedicaItem)->forceFill([
                    'hospital_id' => $hospitalId,
                    'orden_medica_id' => $order->getKey(),
                    'estudio_id' => $item['estudio_id'],
                    'estado' => 'ordenado',
                    'indicaciones' => $item['indicaciones'] ?? null,
                ])->save();
            }
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_order_issued', $order, null, [
                'consulta_medica_id' => $consultation->getKey(),
                'item_count' => count($data['items']),
            ]);
            $this->audit->recordPatientAccess($hospitalId, $consultation->episodio, $actor, 'orden_medica', $order->getKey(), 'creacion');

            return $order->load('items.estudio');
        });
    }

    public function createPrescription(int $hospitalId, int $consultationId, array $data, User $actor): Receta
    {
        return DB::transaction(function () use ($hospitalId, $consultationId, $data, $actor): Receta {
            $consultation = $this->doctorConsultation($hospitalId, $consultationId, $actor);
            $presentationIds = array_column($data['items'], 'presentacion_medicamento_id');
            $presentations = PresentacionMedicamento::query()->whereIn('id', $presentationIds)
                ->where('activa', true)->get()->keyBy('id');
            if ($presentations->count() !== count(array_unique($presentationIds))) {
                throw new ClinicalWorkflowException('medication_presentation_unavailable', 'Una o más presentaciones no existen o están inactivas.');
            }

            $prescription = new Receta;
            $prescription->forceFill([
                'hospital_id' => $hospitalId,
                'consulta_medica_id' => $consultation->getKey(),
                'medico_prescriptor_id' => $consultation->medico_id,
                'estado' => 'firmada',
                'emitida_en' => now(),
                'firmada_en' => now(),
                'indicaciones_generales' => $data['indicaciones_generales'] ?? null,
            ])->save();
            foreach ($data['items'] as $item) {
                (new RecetaItem)->forceFill([
                    'hospital_id' => $hospitalId,
                    'receta_id' => $prescription->getKey(),
                    'presentacion_medicamento_id' => $item['presentacion_medicamento_id'],
                    'dosis' => $item['dosis'],
                    'unidad_dosis' => $item['unidad_dosis'],
                    'via_administracion' => $item['via_administracion'],
                    'frecuencia' => $item['frecuencia'],
                    'duracion_dias' => $item['duracion_dias'] ?? null,
                    'cantidad_prescrita' => $item['cantidad_prescrita'],
                    'indicaciones' => $item['indicaciones'] ?? null,
                ])->save();
            }
            $this->audit->recordOperation($hospitalId, $actor, 'clinical_prescription_issued', $prescription, null, [
                'consulta_medica_id' => $consultation->getKey(),
                'item_count' => count($data['items']),
            ]);
            $this->audit->recordPatientAccess($hospitalId, $consultation->episodio, $actor, 'receta', $prescription->getKey(), 'creacion');

            return $prescription->load('items.presentacion');
        });
    }

    private function doctorConsultation(int $hospitalId, int $consultationId, User $actor): ConsultaMedica
    {
        $doctor = $this->staff->doctor($hospitalId, $actor);

        return ConsultaMedica::query()->forHospital($hospitalId)
            ->where('medico_id', $doctor->getKey())
            ->with('episodio')
            ->findOrFail($consultationId);
    }

    private function patientEpisode(int $hospitalId, int $patientId): EpisodioClinico
    {
        return EpisodioClinico::query()->forHospital($hospitalId)
            ->whereIn('paciente_id', $this->patientFamilyIds($patientId))
            ->latest('iniciado_en')
            ->firstOrFail();
    }

    private function historyFor(Paciente $patient): HistoriaClinica
    {
        return DB::transaction(function () use ($patient): HistoriaClinica {
            $lockedPatient = Paciente::query()->lockForUpdate()->findOrFail($patient->getKey());
            $history = HistoriaClinica::query()
                ->where('paciente_id', $lockedPatient->getKey())
                ->lockForUpdate()
                ->first();
            if ($history !== null) {
                return $history;
            }

            $history = new HistoriaClinica;
            $history->forceFill([
                'paciente_id' => $lockedPatient->getKey(),
                'numero_historia' => 'HC-'.Str::upper(Str::ulid()),
                'estado' => 'activa',
                'abierta_en' => now(),
            ])->save();

            return $history;
        });
    }

    private function canonicalPatientId(int $patientId): int
    {
        $patient = Paciente::query()->findOrFail($patientId);
        $visited = [];
        while ($patient->fusionado_en_paciente_id !== null) {
            if (isset($visited[$patient->getKey()])) {
                throw new ClinicalWorkflowException('patient_identity_link_cycle', 'La vinculación de identidad contiene un ciclo.');
            }
            $visited[$patient->getKey()] = true;
            $patient = Paciente::query()->findOrFail($patient->fusionado_en_paciente_id);
        }

        return (int) $patient->getKey();
    }

    /**
     * @return list<int>
     */
    private function patientFamilyIds(int $patientId): array
    {
        $canonicalId = $this->canonicalPatientId($patientId);
        $ids = [$canonicalId];
        do {
            $nextIds = Paciente::query()->whereIn('fusionado_en_paciente_id', $ids)
                ->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $newIds = array_values(array_diff($nextIds, $ids));
            $ids = array_values(array_unique([...$ids, ...$newIds]));
        } while ($newIds !== []);

        return $ids;
    }
}
