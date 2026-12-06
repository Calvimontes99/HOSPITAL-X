<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Admissions\Services\QueueTurnService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admissions\CallTurnRequest;
use App\Http\Requests\Admissions\SetTurnPriorityRequest;
use App\Http\Requests\Admissions\WaitingScreenRequest;
use App\Http\Resources\Admissions\TurnResource;
use App\Http\Resources\Admissions\WaitingScreenResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TurnController extends Controller
{
    public function __construct(
        private readonly QueueTurnService $turns,
    ) {}

    public function waiting(string $hospital, WaitingScreenRequest $request): AnonymousResourceCollection
    {
        return WaitingScreenResource::collection($this->turns->waitingScreen(
            (int) $request->attributes->get('authorized_hospital_id'),
            $request->validated(),
        ));
    }

    public function show(string $hospital, int $turn, Request $request): TurnResource
    {
        return new TurnResource($this->turns->find(
            (int) $request->attributes->get('authorized_hospital_id'),
            $turn,
        ));
    }

    public function call(CallTurnRequest $request, string $hospital, int $turn): TurnResource
    {
        return new TurnResource($this->turns->call(
            (int) $request->attributes->get('authorized_hospital_id'),
            $turn,
            $request->validated('consultorio_id'),
            $request->user(),
        ));
    }

    public function start(string $hospital, int $turn, Request $request): TurnResource
    {
        return new TurnResource($this->turns->transition(
            (int) $request->attributes->get('authorized_hospital_id'),
            $turn,
            'in_service',
            $request->user(),
        ));
    }

    public function complete(string $hospital, int $turn, Request $request): TurnResource
    {
        return new TurnResource($this->turns->transition(
            (int) $request->attributes->get('authorized_hospital_id'),
            $turn,
            'completed',
            $request->user(),
        ));
    }

    public function cancel(string $hospital, int $turn, Request $request): TurnResource
    {
        return new TurnResource($this->turns->transition(
            (int) $request->attributes->get('authorized_hospital_id'),
            $turn,
            'cancelled',
            $request->user(),
        ));
    }

    public function noShow(string $hospital, int $turn, Request $request): TurnResource
    {
        return new TurnResource($this->turns->transition(
            (int) $request->attributes->get('authorized_hospital_id'),
            $turn,
            'no_show',
            $request->user(),
        ));
    }

    public function priority(SetTurnPriorityRequest $request, string $hospital, int $turn): TurnResource
    {
        return new TurnResource($this->turns->setPriority(
            (int) $request->attributes->get('authorized_hospital_id'),
            $turn,
            (int) $request->validated('prioridad'),
            $request->user(),
        ));
    }
}
