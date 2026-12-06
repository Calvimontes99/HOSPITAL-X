<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Clinical\Services\ElectronicHealthRecordService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\StoreAllergyRequest;
use App\Http\Requests\Clinical\StoreAntecedentRequest;
use App\Http\Requests\Clinical\StoreClinicalAmendmentRequest;
use App\Http\Requests\Clinical\StoreClinicalDiagnosisRequest;
use App\Http\Requests\Clinical\StoreDiagnosticOrderRequest;
use App\Http\Requests\Clinical\StoreMedicalConsultationRequest;
use App\Http\Requests\Clinical\StoreMedicalNoteRequest;
use App\Http\Requests\Clinical\StorePrescriptionRequest;
use App\Http\Resources\Clinical\ClinicalEntityResource;
use App\Http\Resources\Clinical\ClinicalNoteResource;
use App\Http\Resources\Clinical\ClinicalRecordResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ElectronicHealthRecordController extends Controller
{
    public function showPatient(
        Request $request,
        string $hospital,
        int $patient,
        ElectronicHealthRecordService $records,
    ): ClinicalRecordResource {
        $request->validate([
            'motivo_acceso' => ['nullable', 'string', 'min:5', 'max:1000'],
        ]);

        return new ClinicalRecordResource($records->patientRecord(
            (int) $request->route('hospital'),
            $patient,
            $request->user(),
            $request->query('motivo_acceso'),
        ));
    }

    public function storeAntecedent(
        StoreAntecedentRequest $request,
        string $hospital,
        int $patient,
        ElectronicHealthRecordService $records,
    ): JsonResponse {
        return (new ClinicalEntityResource($records->addAntecedent(
            (int) $request->route('hospital'),
            $patient,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function storeAllergy(
        StoreAllergyRequest $request,
        string $hospital,
        int $patient,
        ElectronicHealthRecordService $records,
    ): JsonResponse {
        return (new ClinicalEntityResource($records->addAllergy(
            (int) $request->route('hospital'),
            $patient,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function storeConsultation(
        StoreMedicalConsultationRequest $request,
        string $hospital,
        int $episode,
        ElectronicHealthRecordService $records,
    ): JsonResponse {
        return (new ClinicalEntityResource($records->createConsultation(
            (int) $request->route('hospital'),
            $episode,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function notes(
        Request $request,
        string $hospital,
        int $consultation,
        ElectronicHealthRecordService $records,
    ): AnonymousResourceCollection {
        return ClinicalNoteResource::collection($records->consultationNotes(
            (int) $request->route('hospital'),
            $consultation,
            $request->user(),
        ));
    }

    public function storeNote(
        StoreMedicalNoteRequest $request,
        string $hospital,
        int $consultation,
        ElectronicHealthRecordService $records,
    ): JsonResponse {
        return (new ClinicalNoteResource($records->saveDraftNote(
            (int) $request->route('hospital'),
            $consultation,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function updateDraftNote(
        StoreMedicalNoteRequest $request,
        string $hospital,
        int $note,
        ElectronicHealthRecordService $records,
    ): ClinicalNoteResource {
        return new ClinicalNoteResource($records->updateDraftNote(
            (int) $request->route('hospital'),
            $note,
            $request->validated(),
            $request->user(),
        ));
    }

    public function signNote(
        Request $request,
        string $hospital,
        int $note,
        ElectronicHealthRecordService $records,
    ): ClinicalNoteResource {
        return new ClinicalNoteResource($records->signNote(
            (int) $request->route('hospital'),
            $note,
            $request->user(),
        ));
    }

    public function completeConsultation(
        Request $request,
        string $hospital,
        int $consultation,
        ElectronicHealthRecordService $records,
    ): ClinicalEntityResource {
        return new ClinicalEntityResource($records->completeConsultation(
            (int) $request->route('hospital'),
            $consultation,
            $request->user(),
        ));
    }

    public function amendNote(
        StoreClinicalAmendmentRequest $request,
        string $hospital,
        int $note,
        ElectronicHealthRecordService $records,
    ): JsonResponse {
        return (new ClinicalNoteResource($records->amendNote(
            (int) $request->route('hospital'),
            $note,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function storeDiagnosis(
        StoreClinicalDiagnosisRequest $request,
        string $hospital,
        int $consultation,
        ElectronicHealthRecordService $records,
    ): JsonResponse {
        return (new ClinicalEntityResource($records->addDiagnosis(
            (int) $request->route('hospital'),
            $consultation,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function storeOrder(
        StoreDiagnosticOrderRequest $request,
        string $hospital,
        int $consultation,
        ElectronicHealthRecordService $records,
    ): JsonResponse {
        return (new ClinicalEntityResource($records->createOrder(
            (int) $request->route('hospital'),
            $consultation,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }

    public function storePrescription(
        StorePrescriptionRequest $request,
        string $hospital,
        int $consultation,
        ElectronicHealthRecordService $records,
    ): JsonResponse {
        return (new ClinicalEntityResource($records->createPrescription(
            (int) $request->route('hospital'),
            $consultation,
            $request->validated(),
            $request->user(),
        )))->response()->setStatusCode(201);
    }
}
