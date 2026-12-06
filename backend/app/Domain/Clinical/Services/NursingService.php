<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Admissions\Enums\EpisodioEstado;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Models\PlanCuidados;
use App\Domain\Clinical\Models\PlanCuidadosItem;
use App\Domain\Clinical\Models\ProcedimientoEnfermeria;
use App\Domain\Clinical\Models\RegistroEnfermeria;
use App\Domain\Clinical\Models\SignoVital;
use App\Domain\Clinical\Models\ValoracionEnfermeria;
use App\Domain\Pharmacy\Enums\AdministracionMedicamentoEstado;
use App\Domain\Pharmacy\Enums\RecetaEstado;
use App\Domain\Pharmacy\Models\AdministracionMedicamento;
use App\Domain\Pharmacy\Models\RecetaItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class NursingService
{
    private const PLAN_ITEM_TRANSITIONS = [
        'pendiente' => ['completado', 'omitido', 'cancelado'],
    ];

    public function __construct(
        private readonly ClinicalAuditService $audit,
        private readonly ClinicalStaffResolver $staff,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRecord(
        int $hospitalId,
        int $episodeId,
        array $data,
        string $idempotencyKey,
        User $actor,
    ): RegistroEnfermeria {
        return DB::transaction(function () use ($hospitalId, $episodeId, $data, $idempotencyKey, $actor): RegistroEnfermeria {
            $episode = EpisodioClinico::query()
                ->forHospital($hospitalId)
                ->whereKey($episodeId)
                ->lockForUpdate()
                ->with('paciente')
                ->firstOrFail();
            if ($episode->estado !== EpisodioEstado::Abierto) {
                throw new ClinicalWorkflowException(
                    'nursing_episode_not_open',
                    'Solo se pueden registrar intervenciones en un episodio abierto.',
                );
            }

            $fingerprint = ClinicalRequestFingerprint::make([
                'episodio_clinico_id' => $episodeId,
                'data' => $data,
            ]);
            $existing = RegistroEnfermeria::query()
                ->forHospital($hospitalId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->idempotency_hash, $fingerprint)) {
                    throw new ClinicalWorkflowException(
                        'nursing_idempotency_key_reused',
                        'La clave de idempotencia ya se utilizó con datos distintos.',
                    );
                }

                $this->recordPatientAccess($hospitalId, $episode, $actor, $existing, 'lectura');

                return $this->loadRecord($existing);
            }

            $nurse = $this->staff->nurse($hospitalId, $actor);
            $record = new RegistroEnfermeria;
            $record->forceFill([
                'hospital_id' => $hospitalId,
                'episodio_clinico_id' => $episodeId,
                'enfermero_id' => $nurse->getKey(),
                'registrado_por_user_id' => $actor->getKey(),
                'tipo' => $data['tipo'],
                'nota' => $data['nota'] ?? null,
                'registrado_en' => isset($data['registrado_en'])
                    ? CarbonImmutable::parse($data['registrado_en'])
                    : now(),
                'idempotency_key' => $idempotencyKey,
                'idempotency_hash' => $fingerprint,
            ])->save();

            $this->addStructuredDetails($hospitalId, $record, $data, $actor, (int) $nurse->getKey());
            $this->audit->recordOperation($hospitalId, $actor, 'nursing_record_created', $record, null, [
                'episodio_clinico_id' => $episodeId,
                'tipo' => $record->tipo,
                'signos_vitales' => count($data['signos_vitales'] ?? []),
            ]);
            $this->recordPatientAccess($hospitalId, $episode, $actor, $record, 'creacion');

            return $this->loadRecord($record);
        });
    }

    public function listRecords(int $hospitalId, int $episodeId, User $actor): LengthAwarePaginator
    {
        $episode = EpisodioClinico::query()
            ->forHospital($hospitalId)
            ->with('paciente')
            ->whereKey($episodeId)
            ->firstOrFail();

        $records = RegistroEnfermeria::query()
            ->forHospital($hospitalId)
            ->where('episodio_clinico_id', $episodeId)
            ->with([
                'enfermero.personal',
                'valoracion.signosVitales',
                'procedimientos',
                'administracionesMedicamentos.recetaItem',
            ])
            ->orderByDesc('registrado_en')
            ->paginate(50);

        $this->recordPatientAccess($hospitalId, $episode, $actor, $episode, 'lectura');

        return $records;
    }

    public function updateNote(int $hospitalId, int $recordId, string $note, string $reason, User $actor): RegistroEnfermeria
    {
        return DB::transaction(function () use ($hospitalId, $recordId, $note, $reason, $actor): RegistroEnfermeria {
            $record = RegistroEnfermeria::query()
                ->forHospital($hospitalId)
                ->whereKey($recordId)
                ->lockForUpdate()
                ->with('episodio.paciente')
                ->firstOrFail();
            $nurse = $this->staff->nurse($hospitalId, $actor);
            if ((int) $record->enfermero_id !== (int) $nurse->getKey()) {
                throw new ClinicalWorkflowException(
                    'nursing_record_owner_required',
                    'Solo el profesional responsable puede corregir su nota de enfermería.',
                );
            }

            $previous = $record->nota;
            if ($previous === $note) {
                throw new ClinicalWorkflowException(
                    'nursing_note_unchanged',
                    'La nota no contiene cambios.',
                );
            }

            $record->forceFill(['nota' => $note])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'nursing_note_corrected', $record, [
                'nota' => $previous,
            ], [
                'nota' => $note,
                'justificacion' => $reason,
            ]);
            $this->recordPatientAccess($hospitalId, $record->episodio, $actor, $record, 'actualizacion');

            return $this->loadRecord($record);
        });
    }

    public function createCarePlan(int $hospitalId, int $episodeId, User $actor): PlanCuidados
    {
        return DB::transaction(function () use ($hospitalId, $episodeId, $actor): PlanCuidados {
            $episode = EpisodioClinico::query()
                ->forHospital($hospitalId)
                ->whereKey($episodeId)
                ->lockForUpdate()
                ->with('paciente')
                ->firstOrFail();
            if ($episode->estado !== EpisodioEstado::Abierto) {
                throw new ClinicalWorkflowException(
                    'nursing_episode_not_open',
                    'Solo se puede crear un plan de cuidados para un episodio abierto.',
                );
            }
            if ($episode->planesCuidados()->where('estado', 'activo')->exists()) {
                throw new ClinicalWorkflowException(
                    'active_care_plan_exists',
                    'El episodio ya tiene un plan de cuidados activo.',
                );
            }

            $nurse = $this->staff->nurse($hospitalId, $actor);
            $plan = new PlanCuidados;
            $plan->forceFill([
                'hospital_id' => $hospitalId,
                'episodio_clinico_id' => $episodeId,
                'responsable_enfermero_id' => $nurse->getKey(),
                'estado' => 'activo',
                'inicia_en' => now(),
                'termina_en' => null,
            ])->save();

            $this->audit->recordOperation($hospitalId, $actor, 'nursing_care_plan_created', $plan, null, [
                'episodio_clinico_id' => $episodeId,
                'responsable_enfermero_id' => $nurse->getKey(),
                'estado' => 'activo',
            ]);
            $this->recordPatientAccess($hospitalId, $episode, $actor, $plan, 'creacion');

            return $plan->load('items');
        });
    }

    public function carePlans(int $hospitalId, int $episodeId, User $actor)
    {
        $episode = EpisodioClinico::query()
            ->forHospital($hospitalId)
            ->with('paciente')
            ->whereKey($episodeId)
            ->firstOrFail();
        $plans = PlanCuidados::query()
            ->forHospital($hospitalId)
            ->where('episodio_clinico_id', $episodeId)
            ->with(['responsable.personal', 'items'])
            ->orderByDesc('inicia_en')
            ->get();

        $this->recordPatientAccess($hospitalId, $episode, $actor, $episode, 'lectura');

        return $plans;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCarePlanItem(
        int $hospitalId,
        int $planId,
        array $data,
        string $idempotencyKey,
        User $actor,
    ): PlanCuidadosItem {
        return DB::transaction(function () use ($hospitalId, $planId, $data, $idempotencyKey, $actor): PlanCuidadosItem {
            $plan = PlanCuidados::query()
                ->forHospital($hospitalId)
                ->whereKey($planId)
                ->lockForUpdate()
                ->with('episodio.paciente')
                ->firstOrFail();
            if ($plan->estado !== 'activo') {
                throw new ClinicalWorkflowException(
                    'care_plan_state_conflict',
                    'No se pueden agregar actividades a un plan que no está activo.',
                );
            }
            $nurse = $this->staff->nurse($hospitalId, $actor);
            if ((int) $plan->responsable_enfermero_id !== (int) $nurse->getKey()) {
                throw new ClinicalWorkflowException(
                    'care_plan_owner_required',
                    'Solo el profesional responsable puede agregar actividades al plan.',
                );
            }

            $fingerprint = ClinicalRequestFingerprint::make([
                'plan_cuidados_id' => $planId,
                'data' => $data,
            ]);
            $existing = PlanCuidadosItem::query()
                ->forHospital($hospitalId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->idempotency_hash, $fingerprint)) {
                    throw new ClinicalWorkflowException(
                        'care_plan_item_idempotency_key_reused',
                        'La clave de idempotencia ya se utilizó con datos distintos.',
                    );
                }

                return $existing;
            }

            $item = new PlanCuidadosItem;
            $item->forceFill([
                'hospital_id' => $hospitalId,
                'plan_cuidados_id' => $plan->getKey(),
                'tipo' => $data['tipo'],
                'objetivo' => $data['objetivo'],
                'intervencion' => $data['intervencion'] ?? null,
                'programado_en' => isset($data['programado_en']) ? CarbonImmutable::parse($data['programado_en']) : null,
                'completado_en' => null,
                'estado' => 'pendiente',
                'resultado' => null,
                'idempotency_key' => $idempotencyKey,
                'idempotency_hash' => $fingerprint,
            ])->save();

            $this->audit->recordOperation($hospitalId, $actor, 'nursing_activity_created', $item, null, [
                'plan_cuidados_id' => $plan->getKey(),
                'tipo' => $item->tipo,
                'estado' => 'pendiente',
            ]);
            $this->recordPatientAccess($hospitalId, $plan->episodio, $actor, $item, 'creacion');

            return $item;
        });
    }

    public function transitionCarePlanItem(
        int $hospitalId,
        int $itemId,
        string $nextState,
        ?string $result,
        ?string $reason,
        User $actor,
    ): PlanCuidadosItem {
        return DB::transaction(function () use ($hospitalId, $itemId, $nextState, $result, $reason, $actor): PlanCuidadosItem {
            $item = PlanCuidadosItem::query()
                ->forHospital($hospitalId)
                ->whereKey($itemId)
                ->lockForUpdate()
                ->with('plan.episodio.paciente')
                ->firstOrFail();
            $nurse = $this->staff->nurse($hospitalId, $actor);
            if ((int) $item->plan->responsable_enfermero_id !== (int) $nurse->getKey()) {
                throw new ClinicalWorkflowException(
                    'care_plan_owner_required',
                    'Solo el profesional responsable puede actualizar actividades del plan.',
                );
            }
            if (! in_array($nextState, self::PLAN_ITEM_TRANSITIONS[$item->estado] ?? [], true)) {
                throw new ClinicalWorkflowException(
                    'nursing_activity_transition_invalid',
                    'La transición de estado de la actividad de enfermería no está permitida.',
                );
            }

            $previous = $item->estado;
            $item->forceFill([
                'estado' => $nextState,
                'completado_en' => $nextState === 'completado' ? now() : null,
                'resultado' => $result,
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'nursing_activity_state_changed', $item, [
                'estado' => $previous,
            ], [
                'estado' => $nextState,
                'resultado' => $result,
                'justificacion' => $reason,
            ]);
            $this->recordPatientAccess($hospitalId, $item->plan->episodio, $actor, $item, 'actualizacion');

            return $item->refresh();
        });
    }

    public function closeCarePlan(
        int $hospitalId,
        int $planId,
        string $nextState,
        ?string $reason,
        User $actor,
    ): PlanCuidados {
        return DB::transaction(function () use ($hospitalId, $planId, $nextState, $reason, $actor): PlanCuidados {
            $plan = PlanCuidados::query()
                ->forHospital($hospitalId)
                ->whereKey($planId)
                ->lockForUpdate()
                ->with('episodio.paciente', 'items')
                ->firstOrFail();
            $nurse = $this->staff->nurse($hospitalId, $actor);
            if ((int) $plan->responsable_enfermero_id !== (int) $nurse->getKey()) {
                throw new ClinicalWorkflowException(
                    'care_plan_owner_required',
                    'Solo el profesional responsable puede cerrar el plan.',
                );
            }
            if ($plan->estado !== 'activo' || ! in_array($nextState, ['completado', 'cancelado'], true)) {
                throw new ClinicalWorkflowException(
                    'care_plan_state_transition_invalid',
                    'La transición de estado del plan de cuidados no está permitida.',
                );
            }
            if ($nextState === 'completado' && $plan->items->contains('estado', 'pendiente')) {
                throw new ClinicalWorkflowException(
                    'care_plan_pending_activities',
                    'No se puede completar el plan mientras tenga actividades pendientes.',
                );
            }

            $before = ['estado' => $plan->estado];
            $plan->forceFill([
                'estado' => $nextState,
                'termina_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'nursing_care_plan_closed', $plan, $before, [
                'estado' => $nextState,
                'justificacion' => $reason,
            ]);
            $this->recordPatientAccess($hospitalId, $plan->episodio, $actor, $plan, 'actualizacion');

            return $plan->refresh()->load('items');
        });
    }

    private function addStructuredDetails(
        int $hospitalId,
        RegistroEnfermeria $record,
        array $data,
        User $actor,
        int $nurseId,
    ): void {
        if ($record->tipo === 'valoracion') {
            $assessmentData = $data['valoracion'];
            $assessment = new ValoracionEnfermeria;
            $assessment->forceFill([
                'hospital_id' => $hospitalId,
                'registro_enfermeria_id' => $record->getKey(),
                'nivel_consciencia' => $assessmentData['nivel_consciencia'],
                'riesgo_caida' => $assessmentData['riesgo_caida'],
                'movilidad' => $assessmentData['movilidad'],
                'evaluacion_piel' => $assessmentData['evaluacion_piel'] ?? null,
                'observaciones' => $assessmentData['observaciones'] ?? null,
            ])->save();

            $this->recordVitals(
                $hospitalId,
                $actor,
                $data['signos_vitales'] ?? [],
                null,
                (int) $assessment->getKey(),
            );
        }

        if ($record->tipo === 'procedimiento') {
            $procedureData = $data['procedimiento'];
            $procedure = new ProcedimientoEnfermeria;
            $procedure->forceFill([
                'hospital_id' => $hospitalId,
                'registro_enfermeria_id' => $record->getKey(),
                'realizado_por_enfermero_id' => $nurseId,
                'codigo' => $procedureData['codigo'] ?? null,
                'nombre' => $procedureData['nombre'],
                'resultado' => $procedureData['resultado'] ?? null,
                'realizado_en' => isset($procedureData['realizado_en'])
                    ? CarbonImmutable::parse($procedureData['realizado_en'])
                    : now(),
            ])->save();
        }

        if ($record->tipo === 'medicacion') {
            $this->administerMedication($hospitalId, $record, $data['medicacion'], $actor, $nurseId);
        }

        if ($record->tipo !== 'valoracion' && ($data['signos_vitales'] ?? []) !== []) {
            throw new ClinicalWorkflowException(
                'nursing_vitals_require_assessment',
                'Los signos vitales de enfermería deben estar asociados a una valoración.',
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $vitals
     */
    private function recordVitals(
        int $hospitalId,
        User $actor,
        array $vitals,
        ?int $triageId,
        ?int $assessmentId,
    ): void {
        foreach ($vitals as $vitalData) {
            $vital = new SignoVital;
            $vital->forceFill([
                'hospital_id' => $hospitalId,
                'triaje_id' => $triageId,
                'valoracion_enfermeria_id' => $assessmentId,
                'registrado_por_user_id' => $actor->getKey(),
                'tipo' => $vitalData['tipo'],
                'valor' => $vitalData['valor'],
                'unidad' => $vitalData['unidad'],
                'medido_en' => isset($vitalData['medido_en'])
                    ? CarbonImmutable::parse($vitalData['medido_en'])
                    : now(),
            ])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function administerMedication(
        int $hospitalId,
        RegistroEnfermeria $record,
        array $data,
        User $actor,
        int $nurseId,
    ): void {
        $item = RecetaItem::query()
            ->forHospital($hospitalId)
            ->whereKey($data['receta_item_id'])
            ->with('receta.consulta')
            ->lockForUpdate()
            ->firstOrFail();
        $prescription = $item->receta;
        if (! in_array($prescription->estado, [
            RecetaEstado::Firmada,
            RecetaEstado::ParcialmenteDispensada,
            RecetaEstado::Dispensada,
        ], true) || (int) $prescription->consulta->episodio_clinico_id !== (int) $record->episodio_clinico_id) {
            throw new ClinicalWorkflowException(
                'nursing_medication_order_invalid',
                'La medicación debe corresponder a una receta firmada del mismo episodio.',
            );
        }

        $state = AdministracionMedicamentoEstado::from($data['estado']);
        $administered = $state === AdministracionMedicamentoEstado::Administrado;
        if ($administered && $item->unidad_dosis !== $data['unidad_dosis']) {
            throw new ClinicalWorkflowException(
                'nursing_medication_unit_mismatch',
                'La unidad registrada debe coincidir con la unidad de la orden médica.',
            );
        }

        $administration = new AdministracionMedicamento;
        $administration->forceFill([
            'hospital_id' => $hospitalId,
            'registro_enfermeria_id' => $record->getKey(),
            'receta_id' => $prescription->getKey(),
            'receta_item_id' => $item->getKey(),
            'administrado_por_enfermero_id' => $nurseId,
            'estado' => $state,
            'dosis_administrada' => $administered ? $data['dosis_administrada'] : null,
            'unidad_dosis' => $item->unidad_dosis,
            'administrado_en' => $administered
                ? (isset($data['administrado_en']) ? CarbonImmutable::parse($data['administrado_en']) : now())
                : null,
            'motivo_omision' => $administered ? null : $data['motivo_omision'],
            'observaciones' => $data['observaciones'] ?? null,
        ])->save();

        $this->audit->recordOperation($hospitalId, $actor, 'nursing_medication_recorded', $administration, null, [
            'registro_enfermeria_id' => $record->getKey(),
            'receta_id' => $prescription->getKey(),
            'receta_item_id' => $item->getKey(),
            'estado' => $state->value,
        ]);
    }

    private function loadRecord(RegistroEnfermeria $record): RegistroEnfermeria
    {
        return $record->refresh()->load([
            'episodio.paciente.documentos',
            'enfermero.personal',
            'valoracion.signosVitales',
            'procedimientos',
            'administracionesMedicamentos.recetaItem',
        ]);
    }

    private function recordPatientAccess(
        int $hospitalId,
        EpisodioClinico $episode,
        User $actor,
        Model $resource,
        string $action,
    ): void {
        $this->audit->recordPatientAccess(
            $hospitalId,
            $episode,
            $actor,
            $resource::class,
            $resource->getKey(),
            $action,
        );
    }
}
