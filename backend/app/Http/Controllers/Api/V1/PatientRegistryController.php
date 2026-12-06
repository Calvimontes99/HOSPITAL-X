<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\PatientRegistry\Services\PatientRegistryAuthorizationService;
use App\Domain\PatientRegistry\Services\PatientRegistryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientRegistry\LinkEmergencyRequest;
use App\Http\Requests\PatientRegistry\ResolveTemporaryPatientRequest;
use App\Http\Requests\PatientRegistry\SearchPatientsRequest;
use App\Http\Requests\PatientRegistry\StorePatientRequest;
use App\Http\Requests\PatientRegistry\StoreTemporaryPatientRequest;
use App\Http\Requests\PatientRegistry\UpdatePatientRequest;
use App\Http\Resources\PatientRegistry\PatientResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PatientRegistryController extends Controller
{
    public function __construct(
        private readonly PatientRegistryService $registry,
        private readonly PatientRegistryAuthorizationService $authorization,
    ) {}

    public function index(SearchPatientsRequest $request): JsonResponse
    {
        $hospitalId = (int) $request->attributes->get('authorized_hospital_id');
        $patients = $this->registry->search($hospitalId, $request->validated());
        $this->registry->recordAccess($hospitalId, $patients, $request->user());

        return PatientResource::collection($patients)->response();
    }

    public function show(int $hospital, int $paciente, Request $request): PatientResource
    {
        $patient = $this->registry->find($paciente);
        $this->registry->recordAccess((int) $request->attributes->get('authorized_hospital_id'), [$patient], $request->user());

        return new PatientResource($patient);
    }

    public function store(StorePatientRequest $request): JsonResponse
    {
        if ($request->boolean('confirmar_coincidencia_numero_base')) {
            abort_unless($this->authorization->allows(
                $request->user(),
                (int) $request->attributes->get('authorized_hospital_id'),
                'patients.identity.review',
            ), 403);
        }

        $patient = $this->registry->register(
            (int) $request->attributes->get('authorized_hospital_id'),
            $request->validated(),
            $request->user(),
        );

        return (new PatientResource($patient))->response()->setStatusCode(201);
    }

    public function update(int $hospital, int $paciente, UpdatePatientRequest $request): PatientResource
    {
        return new PatientResource($this->registry->update(
            (int) $request->attributes->get('authorized_hospital_id'),
            $paciente,
            $request->validated(),
            $request->user(),
        ));
    }

    public function storeTemporary(StoreTemporaryPatientRequest $request): JsonResponse
    {
        $temporary = $this->registry->createTemporary(
            (int) $request->attributes->get('authorized_hospital_id'),
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'data' => new PatientResource($temporary->paciente),
            'identificacion_temporal' => [
                'codigo' => $temporary->codigo_temporal,
                'estado' => $temporary->estado,
                'emergencia_ingreso_id' => $temporary->emergencia_ingreso_id,
            ],
        ], 201);
    }

    public function showTemporary(string $hospital, string $codigo, Request $request): JsonResponse
    {
        $temporary = $this->registry->findTemporary(
            (int) $request->attributes->get('authorized_hospital_id'),
            $codigo,
        );
        $patient = $this->registry->find((int) $temporary->paciente_id);
        $this->registry->recordAccess(
            (int) $request->attributes->get('authorized_hospital_id'),
            [$patient],
            $request->user(),
        );

        return response()->json([
            'data' => new PatientResource($patient),
            'identificacion_temporal' => [
                'codigo' => $temporary->codigo_temporal,
                'estado' => $temporary->estado,
                'emergencia_asociada' => $temporary->emergencia_ingreso_id !== null,
                'paciente_definitivo_id' => $temporary->resuelto_a_paciente_id,
            ],
        ]);
    }

    public function linkEmergency(
        string $hospital,
        string $codigo,
        LinkEmergencyRequest $request,
    ): JsonResponse {
        $temporary = $this->registry->linkEmergency(
            (int) $request->attributes->get('authorized_hospital_id'),
            $codigo,
            (int) $request->validated('emergencia_ingreso_id'),
            $request->user(),
        );

        return response()->json([
            'identificacion_temporal' => [
                'codigo' => $temporary->codigo_temporal,
                'estado' => $temporary->estado,
                'emergencia_asociada' => $temporary->emergencia_ingreso_id !== null,
            ],
        ]);
    }

    public function resolveTemporary(
        string $hospital,
        string $codigo,
        ResolveTemporaryPatientRequest $request,
    ): JsonResponse {
        $result = $this->registry->resolveTemporary(
            (int) $request->attributes->get('authorized_hospital_id'),
            $codigo,
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'data' => new PatientResource($result['patient']),
            'identificacion_temporal' => [
                'codigo' => $result['temporary']->codigo_temporal,
                'estado' => $result['temporary']->estado,
                'paciente_definitivo_id' => $result['temporary']->resuelto_a_paciente_id,
            ],
        ]);
    }

    public function verifyDocument(
        int $hospital,
        int $paciente,
        int $documento,
        Request $request,
    ): PatientResource {
        return new PatientResource($this->registry->verifyDocument(
            (int) $request->attributes->get('authorized_hospital_id'),
            $paciente,
            $documento,
            $request->user(),
        ));
    }
}
