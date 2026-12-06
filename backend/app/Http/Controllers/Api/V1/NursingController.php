<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Clinical\Services\NursingService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\CloseCarePlanRequest;
use App\Http\Requests\Clinical\StoreCarePlanItemRequest;
use App\Http\Requests\Clinical\StoreNursingRecordRequest;
use App\Http\Requests\Clinical\TransitionCarePlanItemRequest;
use App\Http\Requests\Clinical\UpdateNursingNoteRequest;
use App\Http\Resources\Clinical\CarePlanItemResource;
use App\Http\Resources\Clinical\CarePlanResource;
use App\Http\Resources\Clinical\NursingRecordResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NursingController extends Controller
{
    public function records(
        Request $request,
        string $hospital,
        int $episode,
        NursingService $nursing,
    ): AnonymousResourceCollection {
        return NursingRecordResource::collection($nursing->listRecords(
            (int) $request->route('hospital'),
            $episode,
            $request->user(),
        ));
    }

    public function storeRecord(
        StoreNursingRecordRequest $request,
        string $hospital,
        int $episode,
        NursingService $nursing,
    ): JsonResponse {
        $data = $request->validated();
        $idempotencyKey = $data['idempotency_key'];
        unset($data['idempotency_key']);

        return (new NursingRecordResource($nursing->createRecord(
            (int) $request->route('hospital'),
            $episode,
            $data,
            $idempotencyKey,
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function updateNote(
        UpdateNursingNoteRequest $request,
        string $hospital,
        int $record,
        NursingService $nursing,
    ): NursingRecordResource {
        $data = $request->validated();

        return new NursingRecordResource($nursing->updateNote(
            (int) $request->route('hospital'),
            $record,
            $data['nota'],
            $data['justificacion'],
            $request->user(),
        ));
    }

    public function carePlans(
        Request $request,
        string $hospital,
        int $episode,
        NursingService $nursing,
    ): AnonymousResourceCollection {
        return CarePlanResource::collection($nursing->carePlans(
            (int) $request->route('hospital'),
            $episode,
            $request->user(),
        ));
    }

    public function storeCarePlan(
        Request $request,
        string $hospital,
        int $episode,
        NursingService $nursing,
    ): JsonResponse {
        return (new CarePlanResource($nursing->createCarePlan(
            (int) $request->route('hospital'),
            $episode,
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function storeCarePlanItem(
        StoreCarePlanItemRequest $request,
        string $hospital,
        int $plan,
        NursingService $nursing,
    ): JsonResponse {
        $data = $request->validated();
        $idempotencyKey = $data['idempotency_key'];
        unset($data['idempotency_key']);

        return (new CarePlanItemResource($nursing->createCarePlanItem(
            (int) $request->route('hospital'),
            $plan,
            $data,
            $idempotencyKey,
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function transitionCarePlanItem(
        TransitionCarePlanItemRequest $request,
        string $hospital,
        int $item,
        NursingService $nursing,
    ): CarePlanItemResource {
        $data = $request->validated();

        return new CarePlanItemResource($nursing->transitionCarePlanItem(
            (int) $request->route('hospital'),
            $item,
            $data['estado'],
            $data['resultado'] ?? null,
            $data['motivo'] ?? null,
            $request->user(),
        ));
    }

    public function closeCarePlan(
        CloseCarePlanRequest $request,
        string $hospital,
        int $plan,
        NursingService $nursing,
    ): CarePlanResource {
        $data = $request->validated();

        return new CarePlanResource($nursing->closeCarePlan(
            (int) $request->route('hospital'),
            $plan,
            $data['estado'],
            $data['motivo'] ?? null,
            $request->user(),
        ));
    }
}
