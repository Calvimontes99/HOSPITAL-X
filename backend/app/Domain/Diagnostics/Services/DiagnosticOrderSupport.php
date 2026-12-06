<?php

namespace App\Domain\Diagnostics\Services;

use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Services\ClinicalAuditService;
use App\Domain\Clinical\Services\ClinicalStaffResolver;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Diagnostics\Models\OrdenMedicaItem;
use App\Models\User;

class DiagnosticOrderSupport
{
    public function __construct(
        private readonly ClinicalStaffResolver $staff,
        private readonly ClinicalAuditService $audit,
    ) {}

    public function activePersonnel(int $hospitalId, User $actor): PersonalHospitalario
    {
        return $this->staff->activePersonnelForActor($hospitalId, $actor);
    }

    public function orderItem(int $hospitalId, int $itemId, string $type, bool $lock = false): OrdenMedicaItem
    {
        $query = OrdenMedicaItem::query()->forHospital($hospitalId)
            ->with(['estudio', 'orden.episodio.paciente'])
            ->whereKey($itemId);
        if ($lock) {
            $query->lockForUpdate();
        }
        $item = $query->firstOrFail();

        if ($item->estudio->tipo !== $type) {
            throw new ClinicalWorkflowException(
                'diagnostic_order_type_mismatch',
                'El ítem médico no corresponde al servicio diagnóstico solicitado.',
            );
        }
        if (in_array($item->estado, ['completado', 'cancelado'], true)
            || $item->orden->estado->value === 'cancelada') {
            throw new ClinicalWorkflowException(
                'diagnostic_order_item_closed',
                'El ítem de la orden médica ya está cerrado.',
            );
        }

        return $item;
    }

    public function syncMedicalOrder(int $hospitalId, int $orderId, User $actor): void
    {
        $order = OrdenMedica::query()->forHospital($hospitalId)
            ->whereKey($orderId)
            ->lockForUpdate()
            ->with('items')
            ->firstOrFail();
        if ($order->estado->value === 'cancelada') {
            return;
        }

        $states = $order->items->pluck('estado');
        $nextState = null;
        if ($states->isNotEmpty() && $states->every(fn (string $state): bool => in_array($state, ['completado', 'cancelado'], true))) {
            $nextState = 'completada';
        } elseif ($states->contains(fn (string $state): bool => in_array($state, ['en_proceso', 'completado'], true))) {
            $nextState = 'en_proceso';
        }

        if ($nextState === null || $order->estado->value === $nextState) {
            return;
        }

        $before = ['estado' => $order->estado->value];
        $order->forceFill(['estado' => $nextState])->save();
        $this->audit->recordOperation($hospitalId, $actor, 'medical_order_state_changed', $order, $before, [
            'estado' => $nextState,
        ]);
    }

    public function setOrderItemState(
        int $hospitalId,
        OrdenMedicaItem $item,
        string $state,
        User $actor,
    ): void {
        if ($item->estado !== $state) {
            $before = ['estado' => $item->estado];
            $item->forceFill(['estado' => $state])->save();
            $this->audit->recordOperation($hospitalId, $actor, 'diagnostic_order_item_state_changed', $item, $before, [
                'estado' => $state,
            ]);
        }

        $this->syncMedicalOrder($hospitalId, (int) $item->orden_medica_id, $actor);
    }

    public function auditPatientAccess(
        int $hospitalId,
        OrdenMedicaItem $item,
        User $actor,
        string $resource,
        ?int $resourceId,
        string $action,
    ): void {
        $this->audit->recordPatientAccess(
            $hospitalId,
            $item->orden->episodio,
            $actor,
            $resource,
            $resourceId,
            $action,
        );
    }
}
