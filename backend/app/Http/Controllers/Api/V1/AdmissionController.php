<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Admissions\Services\AdmissionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admissions\StoreAdmissionRequest;
use App\Http\Resources\Admissions\AdmissionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdmissionController extends Controller
{
    public function __construct(
        private readonly AdmissionService $admissions,
    ) {}

    public function store(StoreAdmissionRequest $request): JsonResponse
    {
        $hospitalId = (int) $request->attributes->get('authorized_hospital_id');
        $ticket = $this->admissions->register($hospitalId, $request->validated(), $request->user());
        $episode = $this->admissions->find($hospitalId, (int) $ticket->episodio_clinico_id);

        return (new AdmissionResource($episode))->response()->setStatusCode(201);
    }

    public function show(string $hospital, int $episode, Request $request): AdmissionResource
    {
        return new AdmissionResource($this->admissions->find(
            (int) $request->attributes->get('authorized_hospital_id'),
            $episode,
        ));
    }

    public function showTicket(string $hospital, int $ficha, Request $request): AdmissionResource
    {
        $ticket = $this->admissions->findByFicha(
            (int) $request->attributes->get('authorized_hospital_id'),
            $ficha,
        );

        return new AdmissionResource($this->admissions->find(
            (int) $request->attributes->get('authorized_hospital_id'),
            (int) $ticket->episodio_clinico_id,
        ));
    }
}
