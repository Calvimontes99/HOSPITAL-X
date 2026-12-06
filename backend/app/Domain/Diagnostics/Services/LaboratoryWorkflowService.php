<?php

namespace App\Domain\Diagnostics\Services;

use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Services\ClinicalAuditService;
use App\Domain\Clinical\Services\ClinicalStaffResolver;
use App\Domain\Diagnostics\Enums\MuestraLaboratorioEstado;
use App\Domain\Diagnostics\Enums\OrdenLaboratorioEstado;
use App\Domain\Diagnostics\Enums\ResultadoLaboratorioEstado;
use App\Domain\Diagnostics\Models\MuestraLaboratorio;
use App\Domain\Diagnostics\Models\OrdenLaboratorio;
use App\Domain\Diagnostics\Models\ResultadoLaboratorio;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LaboratoryWorkflowService
{
    public function __construct(
        private readonly ClinicalAuditService $audit,
        private readonly ClinicalStaffResolver $staff,
        private readonly DiagnosticOrderSupport $orders,
    ) {}

    public function orders(int $hospitalId, array $filters, User $actor): LengthAwarePaginator
    {
        $results = OrdenLaboratorio::query()->forHospital($hospitalId)
            ->with([
                'itemOrden.estudio',
                'itemOrden.orden.episodio.paciente',
                'muestras',
                'resultados.archivos',
            ])
            ->when(isset($filters['estado']), fn ($query) => $query->where('estado', $filters['estado']))
            ->when(isset($filters['paciente_id']), fn ($query) => $query->whereHas(
                'itemOrden.orden.episodio',
                fn ($episode) => $episode->where('paciente_id', $filters['paciente_id']),
            ))
            ->when(isset($filters['desde']), fn ($query) => $query->whereDate('created_at', '>=', $filters['desde']))
            ->when(isset($filters['hasta']), fn ($query) => $query->whereDate('created_at', '<=', $filters['hasta']))
            ->orderByDesc('created_at')
            ->paginate(min((int) ($filters['per_page'] ?? 25), 100));

        foreach ($results->items() as $order) {
            $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, OrdenLaboratorio::class, (int) $order->getKey(), 'lectura');
        }

        return $results;
    }

    public function order(int $hospitalId, int $orderId, User $actor): OrdenLaboratorio
    {
        $order = OrdenLaboratorio::query()->forHospital($hospitalId)
            ->with([
                'itemOrden.estudio',
                'itemOrden.orden.episodio.paciente',
                'muestras',
                'resultados.archivos',
            ])
            ->whereKey($orderId)
            ->firstOrFail();
        $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, OrdenLaboratorio::class, $orderId, 'lectura');

        return $order;
    }

    public function receiveOrder(int $hospitalId, int $itemId, User $actor): OrdenLaboratorio
    {
        return DB::transaction(function () use ($hospitalId, $itemId, $actor): OrdenLaboratorio {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $item = $this->orders->orderItem($hospitalId, $itemId, 'laboratorio', true);
            $laboratoryOrder = OrdenLaboratorio::query()->forHospital($hospitalId)
                ->where('orden_medica_item_id', $itemId)
                ->lockForUpdate()
                ->first();

            if ($laboratoryOrder !== null) {
                if ($laboratoryOrder->estado === OrdenLaboratorioEstado::Cancelada) {
                    throw new ClinicalWorkflowException('laboratory_order_cancelled', 'La orden de laboratorio está cancelada.');
                }

                return $laboratoryOrder->load([
                    'itemOrden.estudio',
                    'itemOrden.orden.episodio.paciente',
                    'muestras',
                    'resultados',
                ]);
            }

            $laboratoryOrder = new OrdenLaboratorio;
            $laboratoryOrder->forceFill([
                'hospital_id' => $hospitalId,
                'orden_medica_item_id' => $item->getKey(),
                'estado' => OrdenLaboratorioEstado::PendienteMuestra,
                'ayuno_requerido' => $item->estudio->requiere_ayuno,
                'observaciones' => $item->indicaciones,
                'recibida_en' => now(),
                'recibida_por_personal_id' => $personnel->getKey(),
            ])->save();
            $this->orders->setOrderItemState($hospitalId, $item, 'en_proceso', $actor);
            $this->audit->recordOperation($hospitalId, $actor, 'laboratory_order_received', $laboratoryOrder, null, [
                'orden_medica_item_id' => $item->getKey(),
                'estado' => OrdenLaboratorioEstado::PendienteMuestra->value,
            ]);
            $this->orders->auditPatientAccess($hospitalId, $item, $actor, OrdenLaboratorio::class, (int) $laboratoryOrder->getKey(), 'creacion');

            return $laboratoryOrder->load([
                'itemOrden.estudio',
                'itemOrden.orden.episodio.paciente',
                'muestras',
                'resultados',
            ]);
        });
    }

    public function collectSample(int $hospitalId, int $orderId, string $sampleType, string $idempotencyKey, User $actor): MuestraLaboratorio
    {
        return DB::transaction(function () use ($hospitalId, $orderId, $sampleType, $idempotencyKey, $actor): MuestraLaboratorio {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $order = $this->lockedOrder($hospitalId, $orderId);
            if (in_array($order->estado, [OrdenLaboratorioEstado::Verificada, OrdenLaboratorioEstado::Cancelada], true)) {
                throw new ClinicalWorkflowException('laboratory_order_closed', 'La orden no acepta nuevas muestras.');
            }

            $existing = MuestraLaboratorio::query()->forHospital($hospitalId)
                ->where('orden_laboratorio_id', $orderId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing !== null) {
                if ($existing->tipo_muestra !== $sampleType) {
                    throw new ClinicalWorkflowException('idempotency_key_reused', 'La clave de idempotencia ya se usó con otros datos.');
                }

                return $existing;
            }

            $sample = new MuestraLaboratorio;
            $sample->forceFill([
                'hospital_id' => $hospitalId,
                'orden_laboratorio_id' => $orderId,
                'recolectada_por_personal_id' => $personnel->getKey(),
                'codigo_barras' => 'LAB-'.$hospitalId.'-'.Str::upper(Str::ulid()),
                'tipo_muestra' => $sampleType,
                'estado' => MuestraLaboratorioEstado::Recolectada,
                'recolectada_en' => now(),
                'idempotency_key' => $idempotencyKey,
            ])->save();

            $before = ['estado' => $order->estado->value];
            if (in_array($order->estado, [OrdenLaboratorioEstado::Ordenada, OrdenLaboratorioEstado::PendienteMuestra], true)) {
                $order->forceFill([
                    'estado' => OrdenLaboratorioEstado::Recolectada,
                    'recolectada_en' => $order->recolectada_en ?? now(),
                ])->save();
                $this->audit->recordOperation($hospitalId, $actor, 'laboratory_sample_collected', $order, $before, [
                    'estado' => OrdenLaboratorioEstado::Recolectada->value,
                    'muestra_id' => $sample->getKey(),
                ]);
            } else {
                $this->audit->recordOperation($hospitalId, $actor, 'laboratory_sample_collected', $sample, null, [
                    'orden_laboratorio_id' => $orderId,
                    'codigo_barras' => $sample->codigo_barras,
                ]);
            }

            $item = $order->itemOrden()->firstOrFail();
            $this->orders->auditPatientAccess($hospitalId, $item, $actor, MuestraLaboratorio::class, (int) $sample->getKey(), 'creacion');

            return $sample;
        });
    }

    public function receiveSample(int $hospitalId, int $sampleId, User $actor): MuestraLaboratorio
    {
        return DB::transaction(function () use ($hospitalId, $sampleId, $actor): MuestraLaboratorio {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $sample = MuestraLaboratorio::query()->forHospital($hospitalId)
                ->whereKey($sampleId)->lockForUpdate()
                ->with('ordenLaboratorio.itemOrden.orden.episodio')
                ->firstOrFail();
            if ($sample->estado !== MuestraLaboratorioEstado::Recolectada) {
                throw new ClinicalWorkflowException('sample_state_conflict', 'Solo se reciben muestras recolectadas.');
            }

            $sample->forceFill([
                'estado' => MuestraLaboratorioEstado::Recibida,
                'recibida_por_personal_id' => $personnel->getKey(),
                'recibida_en' => now(),
            ])->save();
            $order = $this->lockedOrder($hospitalId, (int) $sample->orden_laboratorio_id);
            if (! in_array($order->estado, [OrdenLaboratorioEstado::Verificada, OrdenLaboratorioEstado::Cancelada], true)) {
                $before = ['estado' => $order->estado->value];
                $order->forceFill(['estado' => OrdenLaboratorioEstado::EnProceso])->save();
                if ($before['estado'] !== OrdenLaboratorioEstado::EnProceso->value) {
                    $this->audit->recordOperation($hospitalId, $actor, 'laboratory_order_state_changed', $order, $before, [
                        'estado' => OrdenLaboratorioEstado::EnProceso->value,
                    ]);
                }
            }

            $this->audit->recordOperation($hospitalId, $actor, 'laboratory_sample_received', $sample, [
                'estado' => MuestraLaboratorioEstado::Recolectada->value,
            ], ['estado' => MuestraLaboratorioEstado::Recibida->value]);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $sample->ordenLaboratorio->itemOrden,
                $actor,
                MuestraLaboratorio::class,
                $sampleId,
                'actualizacion',
            );

            return $sample->fresh();
        });
    }

    public function processSample(int $hospitalId, int $sampleId, User $actor): MuestraLaboratorio
    {
        return DB::transaction(function () use ($hospitalId, $sampleId, $actor): MuestraLaboratorio {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $sample = MuestraLaboratorio::query()->forHospital($hospitalId)
                ->whereKey($sampleId)->lockForUpdate()
                ->with('ordenLaboratorio.itemOrden.orden.episodio')
                ->firstOrFail();
            if ($sample->estado !== MuestraLaboratorioEstado::Recibida) {
                throw new ClinicalWorkflowException('sample_state_conflict', 'Solo se procesan muestras recibidas.');
            }

            $sample->forceFill([
                'estado' => MuestraLaboratorioEstado::Procesada,
                'procesada_por_personal_id' => $personnel->getKey(),
                'procesada_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'laboratory_sample_processed', $sample, [
                'estado' => MuestraLaboratorioEstado::Recibida->value,
            ], [
                'estado' => MuestraLaboratorioEstado::Procesada->value,
                'procesada_por_personal_id' => $personnel->getKey(),
            ]);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $sample->ordenLaboratorio->itemOrden,
                $actor,
                MuestraLaboratorio::class,
                $sampleId,
                'actualizacion',
            );

            return $sample->fresh();
        });
    }

    public function rejectSample(int $hospitalId, int $sampleId, string $reason, User $actor): MuestraLaboratorio
    {
        return DB::transaction(function () use ($hospitalId, $sampleId, $reason, $actor): MuestraLaboratorio {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $sample = MuestraLaboratorio::query()->forHospital($hospitalId)
                ->whereKey($sampleId)->lockForUpdate()
                ->with('ordenLaboratorio.itemOrden.orden.episodio')
                ->firstOrFail();
            if (! in_array($sample->estado, [MuestraLaboratorioEstado::Recolectada, MuestraLaboratorioEstado::Recibida], true)) {
                throw new ClinicalWorkflowException('sample_state_conflict', 'La muestra no se puede rechazar desde su estado actual.');
            }

            $before = ['estado' => $sample->estado->value];
            $sample->forceFill([
                'estado' => MuestraLaboratorioEstado::Rechazada,
                'motivo_rechazo' => $reason,
                'rechazada_por_personal_id' => $personnel->getKey(),
                'rechazada_en' => now(),
            ])->save();
            $order = $this->lockedOrder($hospitalId, (int) $sample->orden_laboratorio_id);
            $hasUsableSample = MuestraLaboratorio::query()->forHospital($hospitalId)
                ->where('orden_laboratorio_id', $order->getKey())
                ->whereIn('estado', [
                    MuestraLaboratorioEstado::Recolectada->value,
                    MuestraLaboratorioEstado::Recibida->value,
                    MuestraLaboratorioEstado::Procesada->value,
                ])
                ->exists();
            if (! $hasUsableSample && $order->estado !== OrdenLaboratorioEstado::Verificada) {
                $beforeOrderState = $order->estado;
                $order->forceFill(['estado' => OrdenLaboratorioEstado::PendienteMuestra])->save();
                if ($beforeOrderState !== OrdenLaboratorioEstado::PendienteMuestra) {
                    $this->audit->recordOperation($hospitalId, $actor, 'laboratory_order_state_changed', $order, [
                        'estado' => $beforeOrderState->value,
                    ], [
                        'estado' => OrdenLaboratorioEstado::PendienteMuestra->value,
                    ]);
                }
            }

            $this->audit->recordOperation($hospitalId, $actor, 'laboratory_sample_rejected', $sample, $before, [
                'estado' => MuestraLaboratorioEstado::Rechazada->value,
                'motivo_rechazo' => $reason,
            ]);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $sample->ordenLaboratorio->itemOrden,
                $actor,
                MuestraLaboratorio::class,
                $sampleId,
                'actualizacion',
            );

            return $sample;
        });
    }

    public function createResult(int $hospitalId, int $orderId, array $data, User $actor): ResultadoLaboratorio
    {
        return DB::transaction(function () use ($hospitalId, $orderId, $data, $actor): ResultadoLaboratorio {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $order = $this->lockedOrder($hospitalId, $orderId);
            if (in_array($order->estado, [OrdenLaboratorioEstado::Verificada, OrdenLaboratorioEstado::Cancelada], true)) {
                throw new ClinicalWorkflowException('laboratory_order_closed', 'La orden no acepta nuevos resultados.');
            }

            $sample = MuestraLaboratorio::query()->forHospital($hospitalId)
                ->whereKey($data['muestra_id'])
                ->where('orden_laboratorio_id', $orderId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($sample->estado !== MuestraLaboratorioEstado::Procesada) {
                throw new ClinicalWorkflowException('sample_not_processed', 'Los resultados requieren una muestra procesada.');
            }

            if (isset($data['idempotency_key'])) {
                $existing = ResultadoLaboratorio::query()->forHospital($hospitalId)
                    ->where('orden_laboratorio_id', $orderId)
                    ->where('idempotency_key', $data['idempotency_key'])
                    ->first();
                if ($existing !== null) {
                    if ($this->resultPayloadMatches($existing, $data)) {
                        return $existing;
                    }
                    throw new ClinicalWorkflowException('idempotency_key_reused', 'La clave de idempotencia ya se usó con otros resultados.');
                }
            }

            if (ResultadoLaboratorio::query()->forHospital($hospitalId)
                ->where('orden_laboratorio_id', $orderId)
                ->where('muestra_id', $sample->getKey())
                ->where('analito', $data['analito'])
                ->where('version', 1)
                ->exists()) {
                throw new ClinicalWorkflowException('laboratory_result_already_exists', 'El analito ya tiene un resultado inicial; use el flujo de enmienda.');
            }

            $result = new ResultadoLaboratorio;
            $result->forceFill([
                'hospital_id' => $hospitalId,
                'orden_laboratorio_id' => $orderId,
                'muestra_id' => $sample->getKey(),
                'registrado_por_user_id' => $actor->getKey(),
                'analito' => $data['analito'],
                'valor_numerico' => $data['valor_numerico'] ?? null,
                'valor_textual' => $data['valor_textual'] ?? null,
                'unidad' => $data['unidad'] ?? null,
                'referencia' => $data['referencia'] ?? null,
                'anormalidad' => $data['anormalidad'],
                'estado' => ResultadoLaboratorioEstado::Borrador,
                'resultado_en' => now(),
                'comentario' => $data['comentario'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ])->save();

            $this->audit->recordOperation($hospitalId, $actor, 'laboratory_result_created', $result, null, [
                'orden_laboratorio_id' => $orderId,
                'muestra_id' => $sample->getKey(),
                'analito' => $result->analito,
                'version' => 1,
                'estado' => ResultadoLaboratorioEstado::Borrador->value,
            ]);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $order->itemOrden,
                $actor,
                ResultadoLaboratorio::class,
                (int) $result->getKey(),
                'creacion',
            );

            return $result;
        });
    }

    public function finalizeResult(int $hospitalId, int $resultId, User $actor): ResultadoLaboratorio
    {
        return DB::transaction(function () use ($hospitalId, $resultId, $actor): ResultadoLaboratorio {
            $this->staff->activePersonnelForActor($hospitalId, $actor);
            $result = $this->lockedResult($hospitalId, $resultId);
            if ($result->estado !== ResultadoLaboratorioEstado::Borrador) {
                throw new ClinicalWorkflowException('laboratory_result_state_conflict', 'Solo se finalizan resultados en borrador.');
            }

            $result->forceFill([
                'estado' => ResultadoLaboratorioEstado::Final,
                'resultado_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'laboratory_result_finalized', $result, [
                'estado' => ResultadoLaboratorioEstado::Borrador->value,
            ], ['estado' => ResultadoLaboratorioEstado::Final->value]);
            $this->syncOrderState($hospitalId, (int) $result->orden_laboratorio_id, $actor);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $result->ordenLaboratorio->itemOrden,
                $actor,
                ResultadoLaboratorio::class,
                $resultId,
                'actualizacion',
            );

            return $result->fresh();
        });
    }

    public function verifyResult(int $hospitalId, int $resultId, User $actor): ResultadoLaboratorio
    {
        return DB::transaction(function () use ($hospitalId, $resultId, $actor): ResultadoLaboratorio {
            $this->staff->activePersonnelForActor($hospitalId, $actor);
            $result = $this->lockedResult($hospitalId, $resultId);
            if ($result->estado !== ResultadoLaboratorioEstado::Final) {
                throw new ClinicalWorkflowException('laboratory_result_state_conflict', 'Solo se verifican resultados finalizados.');
            }

            $result->forceFill([
                'estado' => ResultadoLaboratorioEstado::Verificado,
                'verificado_por_user_id' => $actor->getKey(),
                'verificado_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'laboratory_result_verified', $result, [
                'estado' => ResultadoLaboratorioEstado::Final->value,
            ], ['estado' => ResultadoLaboratorioEstado::Verificado->value]);
            $this->syncOrderState($hospitalId, (int) $result->orden_laboratorio_id, $actor);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $result->ordenLaboratorio->itemOrden,
                $actor,
                ResultadoLaboratorio::class,
                $resultId,
                'actualizacion',
            );

            return $result->fresh();
        });
    }

    public function amendResult(int $hospitalId, int $resultId, array $data, User $actor): ResultadoLaboratorio
    {
        return DB::transaction(function () use ($hospitalId, $resultId, $data, $actor): ResultadoLaboratorio {
            $this->staff->activePersonnelForActor($hospitalId, $actor);
            $previous = $this->lockedResult($hospitalId, $resultId);
            if ($previous->estado !== ResultadoLaboratorioEstado::Verificado) {
                throw new ClinicalWorkflowException('laboratory_result_not_verified', 'Solo se enmiendan resultados verificados.');
            }

            $hasNewerVersion = ResultadoLaboratorio::query()->forHospital($hospitalId)
                ->where('orden_laboratorio_id', $previous->orden_laboratorio_id)
                ->where('muestra_id', $previous->muestra_id)
                ->where('analito', $previous->analito)
                ->where('version', '>', $previous->version)
                ->exists();
            if ($hasNewerVersion) {
                throw new ClinicalWorkflowException('laboratory_result_version_not_current', 'La enmienda debe partir de la versión más reciente.');
            }

            $amendment = new ResultadoLaboratorio;
            $amendment->forceFill([
                'hospital_id' => $hospitalId,
                'orden_laboratorio_id' => $previous->orden_laboratorio_id,
                'muestra_id' => $previous->muestra_id,
                'registrado_por_user_id' => $actor->getKey(),
                'analito' => $data['analito'],
                'valor_numerico' => $data['valor_numerico'] ?? null,
                'valor_textual' => $data['valor_textual'] ?? null,
                'unidad' => $data['unidad'] ?? null,
                'referencia' => $data['referencia'] ?? null,
                'anormalidad' => $data['anormalidad'],
                'estado' => ResultadoLaboratorioEstado::Borrador,
                'resultado_en' => now(),
                'comentario' => $data['comentario'] ?? null,
                'version' => $previous->version + 1,
                'enmienda_de_id' => $previous->getKey(),
                'motivo_enmienda' => $data['motivo_enmienda'],
            ])->save();

            $order = $this->lockedOrder($hospitalId, (int) $previous->orden_laboratorio_id);
            $beforeOrderState = $order->estado;
            $order->forceFill(['estado' => OrdenLaboratorioEstado::EnProceso])->save();
            if ($beforeOrderState !== OrdenLaboratorioEstado::EnProceso) {
                $this->audit->recordOperation($hospitalId, $actor, 'laboratory_order_state_changed', $order, [
                    'estado' => $beforeOrderState->value,
                ], [
                    'estado' => OrdenLaboratorioEstado::EnProceso->value,
                    'resultado_enmendado_id' => $amendment->getKey(),
                ]);
            }
            $this->orders->setOrderItemState($hospitalId, $order->itemOrden, 'en_proceso', $actor);
            $this->audit->recordOperation($hospitalId, $actor, 'laboratory_result_amendment_created', $amendment, [
                'resultado_anterior_id' => $previous->getKey(),
                'version' => $previous->version,
                'estado' => $previous->estado->value,
            ], [
                'version' => $amendment->version,
                'motivo_enmienda' => $data['motivo_enmienda'],
                'estado' => ResultadoLaboratorioEstado::Borrador->value,
            ]);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $order->itemOrden,
                $actor,
                ResultadoLaboratorio::class,
                (int) $amendment->getKey(),
                'creacion',
            );

            return $amendment;
        });
    }

    public function patientHistory(int $hospitalId, int $patientId, User $actor): Collection
    {
        Paciente::query()->whereKey($patientId)->firstOrFail();
        $orders = OrdenLaboratorio::query()->forHospital($hospitalId)
            ->with([
                'itemOrden.estudio',
                'itemOrden.orden.episodio.paciente',
                'muestras.resultados',
                'resultados',
            ])
            ->whereHas('itemOrden.orden.episodio', fn ($query) => $query->where('paciente_id', $patientId))
            ->orderByDesc('created_at')
            ->get();
        foreach ($orders as $order) {
            $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, OrdenLaboratorio::class, (int) $order->getKey(), 'lectura');
        }

        return $orders;
    }

    private function lockedOrder(int $hospitalId, int $orderId): OrdenLaboratorio
    {
        return OrdenLaboratorio::query()->forHospital($hospitalId)
            ->whereKey($orderId)->lockForUpdate()
            ->with('itemOrden.orden.episodio')
            ->firstOrFail();
    }

    private function lockedResult(int $hospitalId, int $resultId): ResultadoLaboratorio
    {
        return ResultadoLaboratorio::query()->forHospital($hospitalId)
            ->whereKey($resultId)->lockForUpdate()
            ->with('ordenLaboratorio.itemOrden.orden.episodio')
            ->firstOrFail();
    }

    private function resultPayloadMatches(ResultadoLaboratorio $result, array $data): bool
    {
        return $result->muestra_id === (int) $data['muestra_id']
            && $result->analito === $data['analito']
            && $result->valor_numerico == ($data['valor_numerico'] ?? null)
            && $result->valor_textual === ($data['valor_textual'] ?? null)
            && $result->unidad === ($data['unidad'] ?? null)
            && $result->referencia === ($data['referencia'] ?? null)
            && $result->anormalidad === $data['anormalidad']
            && $result->comentario === ($data['comentario'] ?? null);
    }

    private function syncOrderState(int $hospitalId, int $orderId, User $actor): void
    {
        $latestResults = ResultadoLaboratorio::query()->forHospital($hospitalId)
            ->where('orden_laboratorio_id', $orderId)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('resultados_laboratorio as newer')
                    ->whereColumn('newer.hospital_id', 'resultados_laboratorio.hospital_id')
                    ->whereColumn('newer.orden_laboratorio_id', 'resultados_laboratorio.orden_laboratorio_id')
                    ->whereColumn('newer.muestra_id', 'resultados_laboratorio.muestra_id')
                    ->whereColumn('newer.analito', 'resultados_laboratorio.analito')
                    ->whereColumn('newer.version', '>', 'resultados_laboratorio.version');
            })
            ->get();
        if ($latestResults->isEmpty()) {
            return;
        }

        $allFinal = $latestResults->every(fn (ResultadoLaboratorio $result): bool => in_array(
            $result->estado,
            [ResultadoLaboratorioEstado::Final, ResultadoLaboratorioEstado::Verificado],
            true,
        ));
        $allVerified = $latestResults->every(
            fn (ResultadoLaboratorio $result): bool => $result->estado === ResultadoLaboratorioEstado::Verificado,
        );
        $nextState = $allVerified
            ? OrdenLaboratorioEstado::Verificada
            : ($allFinal ? OrdenLaboratorioEstado::Resultada : OrdenLaboratorioEstado::EnProceso);

        $order = $this->lockedOrder($hospitalId, $orderId);
        $before = ['estado' => $order->estado->value];
        $order->forceFill([
            'estado' => $nextState,
            'resultada_en' => in_array($nextState, [OrdenLaboratorioEstado::Resultada, OrdenLaboratorioEstado::Verificada], true)
                ? ($order->resultada_en ?? now())
                : $order->resultada_en,
            'verificada_en' => $nextState === OrdenLaboratorioEstado::Verificada
                ? ($order->verificada_en ?? now())
                : $order->verificada_en,
        ])->save();
        if ($before['estado'] !== $nextState->value) {
            $this->audit->recordOperation($hospitalId, $actor, 'laboratory_order_state_changed', $order, $before, [
                'estado' => $nextState->value,
            ]);
        }

        $itemState = $nextState === OrdenLaboratorioEstado::Verificada ? 'completado' : 'en_proceso';
        $this->orders->setOrderItemState($hospitalId, $order->itemOrden, $itemState, $actor);
    }
}
