<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Emergency\Services\EmergencyWorkflowService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Emergency\AssignEmergencyRequest;
use App\Http\Requests\Emergency\IndexEmergencyRequest;
use App\Http\Requests\Emergency\StoreEmergencyEvaluationRequest;
use App\Http\Requests\Emergency\TransferEmergencyRequest;
use App\Http\Requests\Emergency\TransitionEmergencyRequest;
use App\Http\Resources\Emergency\EmergencyEvaluationResource;
use App\Http\Resources\Emergency\EmergencyEventResource;
use App\Http\Resources\Emergency\EmergencyResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmergencyController extends Controller
{
    public function index(IndexEmergencyRequest $request, EmergencyWorkflowService $emergencies): AnonymousResourceCollection
    {
        return EmergencyResource::collection($emergencies->list(
            (int) $request->route('hospital'),
            $request->validated(),
            $request->user(),
        ));
    }

    public function show(
        Request $request,
        string $hospital,
        int $emergency,
        EmergencyWorkflowService $emergencies,
    ): EmergencyResource {
        return new EmergencyResource($emergencies->find(
            (int) $request->route('hospital'),
            $emergency,
            $request->user(),
        ));
    }

    public function history(
        Request $request,
        string $hospital,
        int $emergency,
        EmergencyWorkflowService $emergencies,
    ): AnonymousResourceCollection {
        return EmergencyEventResource::collection($emergencies->history(
            (int) $request->route('hospital'),
            $emergency,
            $request->user(),
        ));
    }

    public function evaluations(
        Request $request,
        string $hospital,
        int $emergency,
        EmergencyWorkflowService $emergencies,
    ): AnonymousResourceCollection {
        return EmergencyEvaluationResource::collection($emergencies->evaluations(
            (int) $request->route('hospital'),
            $emergency,
            $request->user(),
        ));
    }

    public function transition(
        TransitionEmergencyRequest $request,
        string $hospital,
        int $emergency,
        EmergencyWorkflowService $emergencies,
    ): EmergencyResource {
        $data = $request->validated();

        return new EmergencyResource($emergencies->transition(
            (int) $request->route('hospital'),
            $emergency,
            $data['estado'],
            $data['motivo'],
            $request->user(),
        ));
    }

    public function assign(
        AssignEmergencyRequest $request,
        string $hospital,
        int $emergency,
        EmergencyWorkflowService $emergencies,
    ): EmergencyResource {
        $data = $request->validated();

        return new EmergencyResource($emergencies->assign(
            (int) $request->route('hospital'),
            $emergency,
            $data['servicio_hospitalario_id'] ?? null,
            $data['responsable_personal_hospitalario_id'] ?? null,
            $request->user(),
        ));
    }

    public function transfer(
        TransferEmergencyRequest $request,
        string $hospital,
        int $emergency,
        EmergencyWorkflowService $emergencies,
    ): EmergencyResource {
        $data = $request->validated();

        return new EmergencyResource($emergencies->transfer(
            (int) $request->route('hospital'),
            $emergency,
            $data['servicio_destino_id'],
            $data['motivo'],
            $request->user(),
        ));
    }

    public function storeEvaluation(
        StoreEmergencyEvaluationRequest $request,
        string $hospital,
        int $emergency,
        EmergencyWorkflowService $emergencies,
    ): JsonResponse {
        return (new EmergencyEvaluationResource($emergencies->evaluate(
            (int) $request->route('hospital'),
            $emergency,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }
}
