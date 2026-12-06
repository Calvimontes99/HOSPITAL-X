<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Emergency\Services\InpatientWorkflowService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inpatient\AssignBedRequest;
use App\Http\Requests\Inpatient\BedFilterRequest;
use App\Http\Requests\Inpatient\CancelInpatientRequestRequest;
use App\Http\Requests\Inpatient\CancelTransferRequest;
use App\Http\Requests\Inpatient\DecideInpatientRequestRequest;
use App\Http\Requests\Inpatient\DischargeRequest;
use App\Http\Requests\Inpatient\IndexHospitalizationsRequest;
use App\Http\Requests\Inpatient\IndexInpatientRequestsRequest;
use App\Http\Requests\Inpatient\ReleaseBedRequest;
use App\Http\Requests\Inpatient\StoreBedRequest;
use App\Http\Requests\Inpatient\StoreInpatientRequestRequest;
use App\Http\Requests\Inpatient\StoreRoomRequest;
use App\Http\Requests\Inpatient\StoreTransferRequest;
use App\Http\Requests\Inpatient\UpdateBedStatusRequest;
use App\Http\Resources\Inpatient\BedAssignmentResource;
use App\Http\Resources\Inpatient\BedResource;
use App\Http\Resources\Inpatient\DischargeResource;
use App\Http\Resources\Inpatient\HospitalizationResource;
use App\Http\Resources\Inpatient\InpatientAdmissionRequestResource;
use App\Http\Resources\Inpatient\RoomResource;
use App\Http\Resources\Inpatient\TransferResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InpatientController extends Controller
{
    public function requests(
        IndexInpatientRequestsRequest $request,
        string $hospital,
        InpatientWorkflowService $inpatient,
    ): AnonymousResourceCollection {
        return InpatientAdmissionRequestResource::collection($inpatient->admissionRequests(
            (int) $request->route('hospital'),
            $request->validated(),
            $request->user(),
        ));
    }

    public function showRequest(
        Request $request,
        string $hospital,
        int $inpatientRequest,
        InpatientWorkflowService $inpatient,
    ): InpatientAdmissionRequestResource {
        return new InpatientAdmissionRequestResource($inpatient->admissionRequest(
            (int) $request->route('hospital'),
            $inpatientRequest,
            $request->user(),
        ));
    }

    public function storeRequest(
        StoreInpatientRequestRequest $request,
        string $hospital,
        int $episode,
        InpatientWorkflowService $inpatient,
    ): JsonResponse {
        return (new InpatientAdmissionRequestResource($inpatient->requestAdmission(
            (int) $request->route('hospital'),
            $episode,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function decideRequest(
        DecideInpatientRequestRequest $request,
        string $hospital,
        int $inpatientRequest,
        InpatientWorkflowService $inpatient,
    ): InpatientAdmissionRequestResource {
        $data = $request->validated();

        return new InpatientAdmissionRequestResource($inpatient->decideAdmission(
            (int) $request->route('hospital'),
            $inpatientRequest,
            $data['decision'],
            $data['motivo_decision'] ?? null,
            $request->user(),
        ));
    }

    public function cancelRequest(
        CancelInpatientRequestRequest $request,
        string $hospital,
        int $inpatientRequest,
        InpatientWorkflowService $inpatient,
    ): InpatientAdmissionRequestResource {
        return new InpatientAdmissionRequestResource($inpatient->cancelAdmissionRequest(
            (int) $request->route('hospital'),
            $inpatientRequest,
            $request->validated('motivo'),
            $request->user(),
        ));
    }

    public function hospitalizations(
        IndexHospitalizationsRequest $request,
        string $hospital,
        InpatientWorkflowService $inpatient,
    ): AnonymousResourceCollection {
        return HospitalizationResource::collection($inpatient->hospitalizations(
            (int) $request->route('hospital'),
            $request->validated(),
            $request->user(),
        ));
    }

    public function showHospitalization(
        Request $request,
        string $hospital,
        int $hospitalization,
        InpatientWorkflowService $inpatient,
    ): HospitalizationResource {
        return new HospitalizationResource($inpatient->hospitalization(
            (int) $request->route('hospital'),
            $hospitalization,
            $request->user(),
        ));
    }

    public function showHospitalizationHistory(
        Request $request,
        string $hospital,
        int $hospitalization,
        InpatientWorkflowService $inpatient,
    ): HospitalizationResource {
        return new HospitalizationResource($inpatient->hospitalization(
            (int) $request->route('hospital'),
            $hospitalization,
            $request->user(),
            true,
        ));
    }

    public function rooms(Request $request, string $hospital, InpatientWorkflowService $inpatient): AnonymousResourceCollection
    {
        return RoomResource::collection($inpatient->rooms((int) $request->route('hospital')));
    }

    public function storeRoom(
        StoreRoomRequest $request,
        string $hospital,
        InpatientWorkflowService $inpatient,
    ): JsonResponse {
        return (new RoomResource($inpatient->createRoom(
            (int) $request->route('hospital'),
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function beds(
        BedFilterRequest $request,
        string $hospital,
        InpatientWorkflowService $inpatient,
    ): AnonymousResourceCollection {
        return BedResource::collection($inpatient->beds(
            (int) $request->route('hospital'),
            $request->validated(),
        ));
    }

    public function bedAvailability(
        BedFilterRequest $request,
        string $hospital,
        InpatientWorkflowService $inpatient,
    ): AnonymousResourceCollection {
        return BedResource::collection($inpatient->beds(
            (int) $request->route('hospital'),
            $request->validated(),
            true,
        ));
    }

    public function storeBed(
        StoreBedRequest $request,
        string $hospital,
        int $room,
        InpatientWorkflowService $inpatient,
    ): JsonResponse {
        return (new BedResource($inpatient->createBed(
            (int) $request->route('hospital'),
            $room,
            $request->validated('codigo'),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function updateBedStatus(
        UpdateBedStatusRequest $request,
        string $hospital,
        int $bed,
        InpatientWorkflowService $inpatient,
    ): BedResource {
        return new BedResource($inpatient->updateBedStatus(
            (int) $request->route('hospital'),
            $bed,
            $request->validated('estado'),
            $request->user(),
        ));
    }

    public function assignBed(
        AssignBedRequest $request,
        string $hospital,
        int $hospitalization,
        InpatientWorkflowService $inpatient,
    ): JsonResponse {
        return (new BedAssignmentResource($inpatient->assignBed(
            (int) $request->route('hospital'),
            $hospitalization,
            $request->validated('cama_id'),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function releaseBed(
        ReleaseBedRequest $request,
        string $hospital,
        int $assignment,
        InpatientWorkflowService $inpatient,
    ): BedAssignmentResource {
        return new BedAssignmentResource($inpatient->releaseBed(
            (int) $request->route('hospital'),
            $assignment,
            $request->validated('motivo'),
            $request->user(),
        ));
    }

    public function storeTransfer(
        StoreTransferRequest $request,
        string $hospital,
        int $hospitalization,
        InpatientWorkflowService $inpatient,
    ): JsonResponse {
        $data = $request->validated();

        return (new TransferResource($inpatient->createTransfer(
            (int) $request->route('hospital'),
            $hospitalization,
            $data['cama_destino_id'],
            $data['motivo'],
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function acceptTransfer(
        Request $request,
        string $hospital,
        int $transfer,
        InpatientWorkflowService $inpatient,
    ): TransferResource {
        return new TransferResource($inpatient->acceptTransfer(
            (int) $request->route('hospital'),
            $transfer,
            $request->user(),
        ));
    }

    public function completeTransfer(
        Request $request,
        string $hospital,
        int $transfer,
        InpatientWorkflowService $inpatient,
    ): TransferResource {
        return new TransferResource($inpatient->completeTransfer(
            (int) $request->route('hospital'),
            $transfer,
            $request->user(),
        ));
    }

    public function cancelTransfer(
        CancelTransferRequest $request,
        string $hospital,
        int $transfer,
        InpatientWorkflowService $inpatient,
    ): TransferResource {
        return new TransferResource($inpatient->cancelTransfer(
            (int) $request->route('hospital'),
            $transfer,
            $request->validated('motivo'),
            $request->user(),
        ));
    }

    public function discharge(
        DischargeRequest $request,
        string $hospital,
        int $hospitalization,
        InpatientWorkflowService $inpatient,
    ): JsonResponse {
        return (new DischargeResource($inpatient->discharge(
            (int) $request->route('hospital'),
            $hospitalization,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }
}
