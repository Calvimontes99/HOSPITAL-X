<?php

namespace App\Domain\Diagnostics\Services;

use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Services\ClinicalAuditService;
use App\Domain\Clinical\Services\ClinicalStaffResolver;
use App\Domain\Diagnostics\Enums\OrdenImagenEstado;
use App\Domain\Diagnostics\Enums\ResultadoImagenEstado;
use App\Domain\Diagnostics\Models\OrdenImagen;
use App\Domain\Diagnostics\Models\ResultadoImagen;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ImagingWorkflowService
{
    public function __construct(
        private readonly ClinicalAuditService $audit,
        private readonly ClinicalStaffResolver $staff,
        private readonly DiagnosticOrderSupport $orders,
    ) {}

    public function orders(int $hospitalId, array $filters, User $actor): LengthAwarePaginator
    {
        $results = OrdenImagen::query()->forHospital($hospitalId)
            ->with([
                'itemOrden.estudio',
                'itemOrden.orden.episodio.paciente',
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
            $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, OrdenImagen::class, (int) $order->getKey(), 'lectura');
        }

        return $results;
    }

    public function order(int $hospitalId, int $orderId, User $actor): OrdenImagen
    {
        $order = OrdenImagen::query()->forHospital($hospitalId)
            ->with([
                'itemOrden.estudio',
                'itemOrden.orden.episodio.paciente',
                'resultados.archivos',
            ])
            ->whereKey($orderId)
            ->firstOrFail();
        $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, OrdenImagen::class, $orderId, 'lectura');

        return $order;
    }

    public function receiveOrder(int $hospitalId, int $itemId, array $data, User $actor): OrdenImagen
    {
        return DB::transaction(function () use ($hospitalId, $itemId, $data, $actor): OrdenImagen {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $item = $this->orders->orderItem($hospitalId, $itemId, 'imagen', true);
            $imagingOrder = OrdenImagen::query()->forHospital($hospitalId)
                ->where('orden_medica_item_id', $itemId)
                ->lockForUpdate()
                ->first();

            if ($imagingOrder !== null) {
                if ($imagingOrder->modalidad !== $data['modalidad']) {
                    throw new ClinicalWorkflowException('imaging_order_already_received', 'La orden ya fue recibida con otra modalidad.');
                }

                return $imagingOrder->load([
                    'itemOrden.estudio',
                    'itemOrden.orden.episodio.paciente',
                    'resultados',
                ]);
            }

            $imagingOrder = new OrdenImagen;
            $imagingOrder->forceFill([
                'hospital_id' => $hospitalId,
                'orden_medica_item_id' => $item->getKey(),
                'modalidad' => $data['modalidad'],
                'region_anatomica' => $data['region_anatomica'] ?? null,
                'estado' => OrdenImagenEstado::Ordenada,
                'recibida_en' => now(),
                'recibida_por_personal_id' => $personnel->getKey(),
            ])->save();
            $this->orders->setOrderItemState($hospitalId, $item, 'en_proceso', $actor);
            $this->audit->recordOperation($hospitalId, $actor, 'imaging_order_received', $imagingOrder, null, [
                'orden_medica_item_id' => $item->getKey(),
                'modalidad' => $imagingOrder->modalidad,
                'estado' => OrdenImagenEstado::Ordenada->value,
            ]);
            $this->orders->auditPatientAccess($hospitalId, $item, $actor, OrdenImagen::class, (int) $imagingOrder->getKey(), 'creacion');

            return $imagingOrder->load([
                'itemOrden.estudio',
                'itemOrden.orden.episodio.paciente',
                'resultados',
            ]);
        });
    }

    public function schedule(int $hospitalId, int $orderId, string $scheduledAt, User $actor): OrdenImagen
    {
        return DB::transaction(function () use ($hospitalId, $orderId, $scheduledAt, $actor): OrdenImagen {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $order = $this->lockedOrder($hospitalId, $orderId);
            if (! in_array($order->estado, [OrdenImagenEstado::Ordenada, OrdenImagenEstado::Programada], true)) {
                throw new ClinicalWorkflowException('imaging_order_state_conflict', 'Solo se programan órdenes recibidas aún no realizadas.');
            }

            $before = [
                'estado' => $order->estado->value,
                'programada_en' => $order->programada_en?->toIso8601String(),
            ];
            $order->forceFill([
                'estado' => OrdenImagenEstado::Programada,
                'programada_en' => $scheduledAt,
                'programada_por_personal_id' => $personnel->getKey(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'imaging_order_scheduled', $order, $before, [
                'estado' => OrdenImagenEstado::Programada->value,
                'programada_en' => $order->programada_en?->toIso8601String(),
            ]);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $order->itemOrden,
                $actor,
                OrdenImagen::class,
                $orderId,
                'actualizacion',
            );

            return $order->load(['itemOrden.estudio', 'resultados']);
        });
    }

    public function startStudy(int $hospitalId, int $orderId, User $actor): OrdenImagen
    {
        return DB::transaction(function () use ($hospitalId, $orderId, $actor): OrdenImagen {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $order = $this->lockedOrder($hospitalId, $orderId);
            if (! in_array($order->estado, [OrdenImagenEstado::Ordenada, OrdenImagenEstado::Programada], true)) {
                throw new ClinicalWorkflowException('imaging_order_state_conflict', 'El estudio no puede iniciarse desde su estado actual.');
            }

            $before = ['estado' => $order->estado->value];
            $order->forceFill([
                'estado' => OrdenImagenEstado::EnProceso,
                'realizada_por_personal_id' => $personnel->getKey(),
            ])->save();
            $this->orders->setOrderItemState($hospitalId, $order->itemOrden, 'en_proceso', $actor);
            $this->audit->recordOperation($hospitalId, $actor, 'imaging_study_started', $order, $before, [
                'estado' => OrdenImagenEstado::EnProceso->value,
                'realizada_por_personal_id' => $personnel->getKey(),
            ]);
            $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, OrdenImagen::class, $orderId, 'actualizacion');

            return $order->load(['itemOrden.estudio', 'resultados']);
        });
    }

    public function completeStudy(int $hospitalId, int $orderId, User $actor): OrdenImagen
    {
        return DB::transaction(function () use ($hospitalId, $orderId, $actor): OrdenImagen {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $order = $this->lockedOrder($hospitalId, $orderId);
            if ($order->estado !== OrdenImagenEstado::EnProceso) {
                throw new ClinicalWorkflowException('imaging_order_state_conflict', 'Solo se completan estudios en proceso.');
            }

            $order->forceFill([
                'estado' => OrdenImagenEstado::Realizada,
                'realizada_en' => now(),
                'completada_por_personal_id' => $personnel->getKey(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'imaging_study_completed', $order, [
                'estado' => OrdenImagenEstado::EnProceso->value,
            ], [
                'estado' => OrdenImagenEstado::Realizada->value,
                'realizada_en' => $order->realizada_en?->toIso8601String(),
                'completada_por_personal_id' => $personnel->getKey(),
            ]);
            $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, OrdenImagen::class, $orderId, 'actualizacion');

            return $order->load(['itemOrden.estudio', 'resultados']);
        });
    }

    public function createReport(int $hospitalId, int $orderId, array $data, User $actor): ResultadoImagen
    {
        return DB::transaction(function () use ($hospitalId, $orderId, $data, $actor): ResultadoImagen {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $order = $this->lockedOrder($hospitalId, $orderId);
            if ($order->estado !== OrdenImagenEstado::Realizada) {
                throw new ClinicalWorkflowException('imaging_order_not_performed', 'El informe requiere un estudio realizado.');
            }

            $latest = $order->resultados()->lockForUpdate()->orderByDesc('version')->first();
            if ($latest !== null && $latest->estado === ResultadoImagenEstado::Borrador) {
                throw new ClinicalWorkflowException('imaging_report_draft_exists', 'La orden ya tiene un informe en borrador.');
            }
            if ($latest !== null) {
                throw new ClinicalWorkflowException('imaging_report_requires_amendment', 'Use el flujo de enmienda para crear otra versión.');
            }

            $report = new ResultadoImagen;
            $report->forceFill([
                'hospital_id' => $hospitalId,
                'orden_imagen_id' => $orderId,
                'redactado_por_personal_id' => $personnel->getKey(),
                'hallazgos' => $data['hallazgos'],
                'impresion_diagnostica' => $data['impresion_diagnostica'],
                'estado' => ResultadoImagenEstado::Borrador,
                'version' => 1,
                'informado_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'imaging_report_draft_created', $report, null, [
                'orden_imagen_id' => $orderId,
                'version' => 1,
                'estado' => ResultadoImagenEstado::Borrador->value,
            ]);
            $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, ResultadoImagen::class, (int) $report->getKey(), 'creacion');

            return $report;
        });
    }

    public function updateDraftReport(int $hospitalId, int $reportId, array $data, User $actor): ResultadoImagen
    {
        return DB::transaction(function () use ($hospitalId, $reportId, $data, $actor): ResultadoImagen {
            $report = $this->lockedReport($hospitalId, $reportId);
            if ($report->estado !== ResultadoImagenEstado::Borrador) {
                throw new ClinicalWorkflowException('imaging_report_signed', 'Un informe firmado no se puede sobrescribir; registre una enmienda.');
            }

            $before = [
                'hallazgos' => $report->hallazgos,
                'impresion_diagnostica' => $report->impresion_diagnostica,
            ];
            $report->forceFill([
                'hallazgos' => $data['hallazgos'],
                'impresion_diagnostica' => $data['impresion_diagnostica'],
                'informado_en' => now(),
            ])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'imaging_report_draft_updated', $report, $before, [
                'hallazgos' => $report->hallazgos,
                'impresion_diagnostica' => $report->impresion_diagnostica,
            ]);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $report->ordenImagen->itemOrden,
                $actor,
                ResultadoImagen::class,
                $reportId,
                'actualizacion',
            );

            return $report;
        });
    }

    public function signReport(int $hospitalId, int $reportId, User $actor): ResultadoImagen
    {
        return DB::transaction(function () use ($hospitalId, $reportId, $actor): ResultadoImagen {
            $doctor = $this->staff->doctor($hospitalId, $actor);
            $report = $this->lockedReport($hospitalId, $reportId);
            if ($report->estado !== ResultadoImagenEstado::Borrador) {
                throw new ClinicalWorkflowException('imaging_report_state_conflict', 'Solo se firman informes en borrador.');
            }
            $order = $this->lockedOrder($hospitalId, (int) $report->orden_imagen_id);
            if (! in_array($order->estado, [OrdenImagenEstado::Realizada, OrdenImagenEstado::Informada], true)) {
                throw new ClinicalWorkflowException('imaging_order_not_performed', 'El estudio debe estar realizado antes de firmar su informe.');
            }

            $report->forceFill([
                'estado' => ResultadoImagenEstado::Firmado,
                'radiologo_medico_id' => $doctor->getKey(),
                'firmado_por_user_id' => $actor->getKey(),
                'firmado_en' => now(),
            ])->save();
            $order->forceFill(['estado' => OrdenImagenEstado::Informada])->save();
            $this->orders->setOrderItemState($hospitalId, $order->itemOrden, 'completado', $actor);
            $this->audit->recordOperation($hospitalId, $actor, 'imaging_report_signed', $report, [
                'estado' => ResultadoImagenEstado::Borrador->value,
            ], [
                'estado' => ResultadoImagenEstado::Firmado->value,
                'radiologo_medico_id' => $doctor->getKey(),
                'version' => $report->version,
            ]);
            $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, ResultadoImagen::class, $reportId, 'actualizacion');

            return $report->load('archivos');
        });
    }

    public function amendReport(int $hospitalId, int $reportId, array $data, User $actor): ResultadoImagen
    {
        return DB::transaction(function () use ($hospitalId, $reportId, $data, $actor): ResultadoImagen {
            $personnel = $this->staff->activePersonnelForActor($hospitalId, $actor);
            $doctor = $this->staff->doctor($hospitalId, $actor);
            $previous = $this->lockedReport($hospitalId, $reportId);
            if ($previous->estado !== ResultadoImagenEstado::Firmado) {
                throw new ClinicalWorkflowException('imaging_report_not_signed', 'Solo se enmiendan informes firmados.');
            }
            if ($previous->ordenImagen->resultados()->where('version', '>', $previous->version)->exists()) {
                throw new ClinicalWorkflowException('imaging_report_version_not_current', 'La enmienda debe partir de la versión más reciente.');
            }

            $amendment = new ResultadoImagen;
            $amendment->forceFill([
                'hospital_id' => $hospitalId,
                'orden_imagen_id' => $previous->orden_imagen_id,
                'redactado_por_personal_id' => $personnel->getKey(),
                'hallazgos' => $data['hallazgos'],
                'impresion_diagnostica' => $data['impresion_diagnostica'],
                'estado' => ResultadoImagenEstado::Borrador,
                'version' => $previous->version + 1,
                'enmienda_de_id' => $previous->getKey(),
                'motivo_enmienda' => $data['motivo_enmienda'],
                'informado_en' => now(),
            ])->save();

            $order = $this->lockedOrder($hospitalId, (int) $previous->orden_imagen_id);
            $previousOrderState = $order->estado;
            $order->forceFill(['estado' => OrdenImagenEstado::Realizada])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'imaging_order_amendment_started', $order, [
                'estado' => $previousOrderState->value,
            ], [
                'estado' => OrdenImagenEstado::Realizada->value,
                'informe_anterior_id' => $previous->getKey(),
                'nueva_version' => $amendment->version,
            ]);
            $this->orders->setOrderItemState($hospitalId, $order->itemOrden, 'en_proceso', $actor);
            $this->audit->recordOperation($hospitalId, $actor, 'imaging_report_amendment_created', $amendment, [
                'informe_anterior_id' => $previous->getKey(),
                'version' => $previous->version,
                'estado' => $previous->estado->value,
            ], [
                'version' => $amendment->version,
                'motivo_enmienda' => $data['motivo_enmienda'],
                'estado' => ResultadoImagenEstado::Borrador->value,
            ]);
            $this->orders->auditPatientAccess(
                $hospitalId,
                $order->itemOrden,
                $actor,
                ResultadoImagen::class,
                (int) $amendment->getKey(),
                'creacion',
            );

            return $amendment;
        });
    }

    public function patientHistory(int $hospitalId, int $patientId, User $actor): Collection
    {
        Paciente::query()->whereKey($patientId)->firstOrFail();
        $orders = OrdenImagen::query()->forHospital($hospitalId)
            ->with(['itemOrden.estudio', 'itemOrden.orden.episodio.paciente', 'resultados.archivos'])
            ->whereHas('itemOrden.orden.episodio', fn ($query) => $query->where('paciente_id', $patientId))
            ->orderByDesc('created_at')
            ->get();
        foreach ($orders as $order) {
            $this->orders->auditPatientAccess($hospitalId, $order->itemOrden, $actor, OrdenImagen::class, (int) $order->getKey(), 'lectura');
        }

        return $orders;
    }

    private function lockedOrder(int $hospitalId, int $orderId): OrdenImagen
    {
        return OrdenImagen::query()->forHospital($hospitalId)
            ->whereKey($orderId)->lockForUpdate()
            ->with('itemOrden.orden.episodio')
            ->firstOrFail();
    }

    private function lockedReport(int $hospitalId, int $reportId): ResultadoImagen
    {
        return ResultadoImagen::query()->forHospital($hospitalId)
            ->whereKey($reportId)->lockForUpdate()
            ->with('ordenImagen.itemOrden.orden.episodio')
            ->firstOrFail();
    }
}
