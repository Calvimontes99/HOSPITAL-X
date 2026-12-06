<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Clinical\Services\TriageProtocolService;
use App\Domain\Clinical\Services\TriageService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\CancelTriageRequest;
use App\Http\Requests\Clinical\ChangeTriagePriorityRequest;
use App\Http\Requests\Clinical\StoreTriageProtocolRequest;
use App\Http\Requests\Clinical\StoreTriageRequest;
use App\Http\Resources\Clinical\TriagePriorityHistoryResource;
use App\Http\Resources\Clinical\TriageProtocolResource;
use App\Http\Resources\Clinical\TriageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TriageController extends Controller
{
    public function protocols(Request $request, TriageProtocolService $protocols): AnonymousResourceCollection
    {
        return TriageProtocolResource::collection($protocols->list((int) $request->route('hospital')));
    }

    public function storeProtocol(
        StoreTriageProtocolRequest $request,
        TriageProtocolService $protocols,
    ): JsonResponse {
        return (new TriageProtocolResource($protocols->create(
            (int) $request->route('hospital'),
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function activateProtocol(
        Request $request,
        string $hospital,
        int $protocol,
        TriageProtocolService $protocols,
    ): TriageProtocolResource {
        return new TriageProtocolResource($protocols->activate(
            (int) $request->route('hospital'),
            $protocol,
            $request->user(),
        ));
    }

    public function history(
        Request $request,
        string $hospital,
        int $episode,
        TriageService $triage,
    ): AnonymousResourceCollection {
        return TriageResource::collection($triage->history(
            (int) $request->route('hospital'),
            $episode,
            $request->user(),
        ));
    }

    public function store(
        StoreTriageRequest $request,
        string $hospital,
        int $episode,
        TriageService $triage,
    ): JsonResponse {
        $data = $request->validated();
        $idempotencyKey = $data['idempotency_key'];
        unset($data['idempotency_key']);

        return (new TriageResource($triage->create(
            (int) $request->route('hospital'),
            $episode,
            $data,
            $idempotencyKey,
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function show(
        Request $request,
        string $hospital,
        int $triage,
        TriageService $service,
    ): TriageResource {
        return new TriageResource($service->find(
            (int) $request->route('hospital'),
            $triage,
            $request->user(),
        ));
    }

    public function priorityHistory(
        Request $request,
        string $hospital,
        int $triage,
        TriageService $service,
    ): AnonymousResourceCollection {
        return TriagePriorityHistoryResource::collection($service->priorityHistory(
            (int) $request->route('hospital'),
            $triage,
            $request->user(),
        ));
    }

    public function changePriority(
        ChangeTriagePriorityRequest $request,
        string $hospital,
        int $triage,
        TriageService $service,
    ): TriageResource {
        $data = $request->validated();

        return new TriageResource($service->changePriority(
            (int) $request->route('hospital'),
            $triage,
            $data['nivel_prioridad'],
            $data['justificacion'],
            $request->user(),
        ));
    }

    public function complete(
        Request $request,
        string $hospital,
        int $triage,
        TriageService $service,
    ): TriageResource {
        return new TriageResource($service->complete(
            (int) $request->route('hospital'),
            $triage,
            $request->user(),
        ));
    }

    public function cancel(
        CancelTriageRequest $request,
        string $hospital,
        int $triage,
        TriageService $service,
    ): TriageResource {
        return new TriageResource($service->cancel(
            (int) $request->route('hospital'),
            $triage,
            $request->validated('motivo'),
            $request->user(),
        ));
    }
}
