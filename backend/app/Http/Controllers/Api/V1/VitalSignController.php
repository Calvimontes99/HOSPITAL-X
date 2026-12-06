<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Clinical\Services\VitalSignService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\RecordVitalSignRequest;
use App\Http\Resources\Clinical\VitalSignResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VitalSignController extends Controller
{
    public function index(
        Request $request,
        string $hospital,
        int $episode,
        VitalSignService $vitals,
    ): AnonymousResourceCollection {
        return VitalSignResource::collection($vitals->forEpisode(
            (int) $request->route('hospital'),
            $episode,
            $request->user(),
        ));
    }

    public function store(
        RecordVitalSignRequest $request,
        string $hospital,
        int $episode,
        VitalSignService $vitals,
    ): JsonResponse {
        $data = $request->validated();
        $idempotencyKey = $data['idempotency_key'];
        unset($data['idempotency_key']);

        return (new VitalSignResource($vitals->record(
            (int) $request->route('hospital'),
            $episode,
            $data,
            $idempotencyKey,
            $request->user(),
        )))->response()->setStatusCode(201);
    }
}
