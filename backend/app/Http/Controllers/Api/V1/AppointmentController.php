<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Admissions\Enums\EpisodioTipo;
use App\Domain\Admissions\Models\Cita;
use App\Domain\Admissions\Services\AdmissionService;
use App\Domain\Admissions\Services\AppointmentService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admissions\AppointmentArrivalRequest;
use App\Http\Requests\Admissions\AppointmentAvailabilityRequest;
use App\Http\Requests\Admissions\CancelAppointmentRequest;
use App\Http\Requests\Admissions\RescheduleAppointmentRequest;
use App\Http\Requests\Admissions\SearchAppointmentsRequest;
use App\Http\Requests\Admissions\StoreAppointmentRequest;
use App\Http\Resources\Admissions\AdmissionResource;
use App\Http\Resources\Admissions\AppointmentResource;
use App\Http\Resources\Admissions\AvailabilitySlotResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly AdmissionService $admissions,
    ) {}

    public function index(SearchAppointmentsRequest $request): AnonymousResourceCollection
    {
        $appointments = $this->appointments->search(
            (int) $request->attributes->get('authorized_hospital_id'),
            $request->validated(),
        );

        return AppointmentResource::collection($appointments);
    }

    public function availability(AppointmentAvailabilityRequest $request): AnonymousResourceCollection
    {
        $slots = $this->appointments->availability(
            (int) $request->attributes->get('authorized_hospital_id'),
            $request->validated(),
        );

        return AvailabilitySlotResource::collection(collect($slots));
    }

    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        $appointment = $this->appointments->create(
            (int) $request->attributes->get('authorized_hospital_id'),
            $request->validated(),
            $request->user(),
        );

        return (new AppointmentResource($appointment))->response()->setStatusCode(201);
    }

    public function show(string $hospital, int $appointment, Request $request): AppointmentResource
    {
        $model = Cita::query()
            ->forHospital((int) $request->attributes->get('authorized_hospital_id'))
            ->with(['paciente', 'medico.personal', 'especialidad', 'servicio', 'horario.asignacionConsultorio.consultorio'])
            ->whereKey($appointment)
            ->firstOrFail();

        return new AppointmentResource($model);
    }

    public function reschedule(RescheduleAppointmentRequest $request, string $hospital, int $appointment): AppointmentResource
    {
        return new AppointmentResource($this->appointments->reschedule(
            (int) $request->attributes->get('authorized_hospital_id'),
            $appointment,
            $request->validated(),
            $request->user(),
        ));
    }

    public function cancel(CancelAppointmentRequest $request, string $hospital, int $appointment): AppointmentResource
    {
        return new AppointmentResource($this->appointments->cancel(
            (int) $request->attributes->get('authorized_hospital_id'),
            $appointment,
            $request->validated('motivo_cancelacion'),
            $request->user(),
        ));
    }

    public function confirm(string $hospital, int $appointment, Request $request): AppointmentResource
    {
        return new AppointmentResource($this->appointments->confirm(
            (int) $request->attributes->get('authorized_hospital_id'),
            $appointment,
            $request->user(),
        ));
    }

    public function arrive(AppointmentArrivalRequest $request, string $hospital, int $appointment): JsonResponse
    {
        $data = $request->validated();
        $data['cita_id'] = $appointment;
        $data['tipo'] = $data['tipo'] ?? EpisodioTipo::Ambulatorio->value;
        $ticket = $this->admissions->register(
            (int) $request->attributes->get('authorized_hospital_id'),
            $data,
            $request->user(),
        );
        $episode = $this->admissions->find(
            (int) $request->attributes->get('authorized_hospital_id'),
            (int) $ticket->episodio_clinico_id,
        );

        return (new AdmissionResource($episode))->response();
    }

    public function attended(string $hospital, int $appointment, Request $request): AppointmentResource
    {
        return new AppointmentResource($this->appointments->markAttended(
            (int) $request->attributes->get('authorized_hospital_id'),
            $appointment,
            $request->user(),
        ));
    }

    public function noShow(string $hospital, int $appointment, Request $request): AppointmentResource
    {
        return new AppointmentResource($this->appointments->markNoShow(
            (int) $request->attributes->get('authorized_hospital_id'),
            $appointment,
            $request->user(),
        ));
    }
}
