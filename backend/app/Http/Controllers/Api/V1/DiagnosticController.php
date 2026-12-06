<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Diagnostics\Services\DiagnosticFileService;
use App\Domain\Diagnostics\Services\ImagingWorkflowService;
use App\Domain\Diagnostics\Services\LaboratoryWorkflowService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Diagnostics\AmendImagingReportRequest;
use App\Http\Requests\Diagnostics\AmendLaboratoryResultRequest;
use App\Http\Requests\Diagnostics\IndexDiagnosticOrdersRequest;
use App\Http\Requests\Diagnostics\ReceiveImagingOrderRequest;
use App\Http\Requests\Diagnostics\RejectLaboratorySampleRequest;
use App\Http\Requests\Diagnostics\ScheduleImagingOrderRequest;
use App\Http\Requests\Diagnostics\StoreImagingReportRequest;
use App\Http\Requests\Diagnostics\StoreLaboratoryResultRequest;
use App\Http\Requests\Diagnostics\StoreLaboratorySampleRequest;
use App\Http\Requests\Diagnostics\UploadDiagnosticFileRequest;
use App\Http\Resources\Diagnostics\DiagnosticFileResource;
use App\Http\Resources\Diagnostics\ImagingOrderResource;
use App\Http\Resources\Diagnostics\ImagingReportResource;
use App\Http\Resources\Diagnostics\LaboratoryOrderResource;
use App\Http\Resources\Diagnostics\LaboratoryResultResource;
use App\Http\Resources\Diagnostics\SampleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DiagnosticController extends Controller
{
    public function laboratoryOrders(
        IndexDiagnosticOrdersRequest $request,
        LaboratoryWorkflowService $laboratory,
    ): AnonymousResourceCollection {
        return LaboratoryOrderResource::collection($laboratory->orders(
            (int) $request->route('hospital'),
            $request->validated(),
            $request->user(),
        ));
    }

    public function laboratoryOrder(
        Request $request,
        int $hospital,
        int $order,
        LaboratoryWorkflowService $laboratory,
    ): LaboratoryOrderResource {
        return new LaboratoryOrderResource($laboratory->order(
            $hospital,
            $order,
            $request->user(),
        ));
    }

    public function receiveLaboratoryOrder(
        Request $request,
        int $hospital,
        int $item,
        LaboratoryWorkflowService $laboratory,
    ): LaboratoryOrderResource {
        return new LaboratoryOrderResource($laboratory->receiveOrder(
            $hospital,
            $item,
            $request->user(),
        ));
    }

    public function collectLaboratorySample(
        StoreLaboratorySampleRequest $request,
        int $hospital,
        int $order,
        LaboratoryWorkflowService $laboratory,
    ): JsonResponse {
        $data = $request->validated();
        $sample = $laboratory->collectSample(
            $hospital,
            $order,
            $data['tipo_muestra'],
            $data['idempotency_key'],
            $request->user(),
        );

        return (new SampleResource($sample))->response()->setStatusCode($sample->wasRecentlyCreated ? 201 : 200);
    }

    public function receiveLaboratorySample(
        Request $request,
        int $hospital,
        int $sample,
        LaboratoryWorkflowService $laboratory,
    ): SampleResource {
        return new SampleResource($laboratory->receiveSample(
            $hospital,
            $sample,
            $request->user(),
        ));
    }

    public function processLaboratorySample(
        Request $request,
        int $hospital,
        int $sample,
        LaboratoryWorkflowService $laboratory,
    ): SampleResource {
        return new SampleResource($laboratory->processSample(
            $hospital,
            $sample,
            $request->user(),
        ));
    }

    public function rejectLaboratorySample(
        RejectLaboratorySampleRequest $request,
        int $hospital,
        int $sample,
        LaboratoryWorkflowService $laboratory,
    ): SampleResource {
        return new SampleResource($laboratory->rejectSample(
            $hospital,
            $sample,
            $request->validated('motivo_rechazo'),
            $request->user(),
        ));
    }

    public function createLaboratoryResult(
        StoreLaboratoryResultRequest $request,
        int $hospital,
        int $order,
        LaboratoryWorkflowService $laboratory,
    ): JsonResponse {
        $result = $laboratory->createResult(
            $hospital,
            $order,
            $request->validated(),
            $request->user(),
        );

        return (new LaboratoryResultResource($result))->response()->setStatusCode($result->wasRecentlyCreated ? 201 : 200);
    }

    public function finalizeLaboratoryResult(
        Request $request,
        int $hospital,
        int $result,
        LaboratoryWorkflowService $laboratory,
    ): LaboratoryResultResource {
        return new LaboratoryResultResource($laboratory->finalizeResult(
            $hospital,
            $result,
            $request->user(),
        ));
    }

    public function verifyLaboratoryResult(
        Request $request,
        int $hospital,
        int $result,
        LaboratoryWorkflowService $laboratory,
    ): LaboratoryResultResource {
        return new LaboratoryResultResource($laboratory->verifyResult(
            $hospital,
            $result,
            $request->user(),
        ));
    }

    public function amendLaboratoryResult(
        AmendLaboratoryResultRequest $request,
        int $hospital,
        int $result,
        LaboratoryWorkflowService $laboratory,
    ): JsonResponse {
        $result = $laboratory->amendResult(
            $hospital,
            $result,
            $request->validated(),
            $request->user(),
        );

        return (new LaboratoryResultResource($result))->response()->setStatusCode(201);
    }

    public function laboratoryHistory(
        Request $request,
        int $hospital,
        int $patient,
        LaboratoryWorkflowService $laboratory,
    ): AnonymousResourceCollection {
        return LaboratoryOrderResource::collection($laboratory->patientHistory(
            $hospital,
            $patient,
            $request->user(),
        ));
    }

    public function imagingOrders(
        IndexDiagnosticOrdersRequest $request,
        ImagingWorkflowService $imaging,
    ): AnonymousResourceCollection {
        return ImagingOrderResource::collection($imaging->orders(
            (int) $request->route('hospital'),
            $request->validated(),
            $request->user(),
        ));
    }

    public function imagingOrder(
        Request $request,
        int $hospital,
        int $order,
        ImagingWorkflowService $imaging,
    ): ImagingOrderResource {
        return new ImagingOrderResource($imaging->order(
            $hospital,
            $order,
            $request->user(),
        ));
    }

    public function receiveImagingOrder(
        ReceiveImagingOrderRequest $request,
        int $hospital,
        int $item,
        ImagingWorkflowService $imaging,
    ): ImagingOrderResource {
        return new ImagingOrderResource($imaging->receiveOrder(
            $hospital,
            $item,
            $request->validated(),
            $request->user(),
        ));
    }

    public function scheduleImagingOrder(
        ScheduleImagingOrderRequest $request,
        int $hospital,
        int $order,
        ImagingWorkflowService $imaging,
    ): ImagingOrderResource {
        return new ImagingOrderResource($imaging->schedule(
            $hospital,
            $order,
            $request->validated('programada_en'),
            $request->user(),
        ));
    }

    public function startImagingStudy(
        Request $request,
        int $hospital,
        int $order,
        ImagingWorkflowService $imaging,
    ): ImagingOrderResource {
        return new ImagingOrderResource($imaging->startStudy(
            $hospital,
            $order,
            $request->user(),
        ));
    }

    public function completeImagingStudy(
        Request $request,
        int $hospital,
        int $order,
        ImagingWorkflowService $imaging,
    ): ImagingOrderResource {
        return new ImagingOrderResource($imaging->completeStudy(
            $hospital,
            $order,
            $request->user(),
        ));
    }

    public function createImagingReport(
        StoreImagingReportRequest $request,
        int $hospital,
        int $order,
        ImagingWorkflowService $imaging,
    ): JsonResponse {
        return (new ImagingReportResource($imaging->createReport(
            $hospital,
            $order,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function updateImagingReport(
        StoreImagingReportRequest $request,
        int $hospital,
        int $report,
        ImagingWorkflowService $imaging,
    ): ImagingReportResource {
        return new ImagingReportResource($imaging->updateDraftReport(
            $hospital,
            $report,
            $request->validated(),
            $request->user(),
        ));
    }

    public function signImagingReport(
        Request $request,
        int $hospital,
        int $report,
        ImagingWorkflowService $imaging,
    ): ImagingReportResource {
        return new ImagingReportResource($imaging->signReport(
            $hospital,
            $report,
            $request->user(),
        ));
    }

    public function amendImagingReport(
        AmendImagingReportRequest $request,
        int $hospital,
        int $report,
        ImagingWorkflowService $imaging,
    ): JsonResponse {
        return (new ImagingReportResource($imaging->amendReport(
            $hospital,
            $report,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function imagingHistory(
        Request $request,
        int $hospital,
        int $patient,
        ImagingWorkflowService $imaging,
    ): AnonymousResourceCollection {
        return ImagingOrderResource::collection($imaging->patientHistory(
            $hospital,
            $patient,
            $request->user(),
        ));
    }

    public function uploadFile(
        UploadDiagnosticFileRequest $request,
        int $hospital,
        int $item,
        DiagnosticFileService $files,
    ): JsonResponse {
        return (new DiagnosticFileResource($files->store(
            $hospital,
            $item,
            $request->file('archivo'),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function downloadFile(
        Request $request,
        int $hospital,
        int $file,
        DiagnosticFileService $files,
    ): Response {
        return $files->download($hospital, $file, $request->user());
    }
}
