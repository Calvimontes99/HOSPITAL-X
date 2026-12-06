<?php

use App\Http\Controllers\Api\V1\AdmissionController;
use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\ClinicalAlertController;
use App\Http\Controllers\Api\V1\DiagnosticController;
use App\Http\Controllers\Api\V1\ElectronicHealthRecordController;
use App\Http\Controllers\Api\V1\EmergencyController;
use App\Http\Controllers\Api\V1\InpatientController;
use App\Http\Controllers\Api\V1\NursingController;
use App\Http\Controllers\Api\V1\PatientRegistryController;
use App\Http\Controllers\Api\V1\TriageController;
use App\Http\Controllers\Api\V1\TurnController;
use App\Http\Controllers\Api\V1\VitalSignController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json(['status' => 'ok']);
    });

    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:sanctum');

    Route::prefix('hospitals/{hospital}/patients')
        ->middleware('auth:sanctum')
        ->group(function (): void {
            Route::get('/', [PatientRegistryController::class, 'index'])
                ->middleware('hospital.permission:patients.view');
            Route::post('/', [PatientRegistryController::class, 'store'])
                ->middleware('hospital.permission:patients.create');
            Route::post('/temporary-identifications', [PatientRegistryController::class, 'storeTemporary'])
                ->middleware('hospital.permission:patients.identity.temporary');
            Route::get('/temporary-identifications/{codigo}', [PatientRegistryController::class, 'showTemporary'])
                ->middleware('hospital.permission:patients.view');
            Route::post('/temporary-identifications/{codigo}/emergency', [PatientRegistryController::class, 'linkEmergency'])
                ->middleware('hospital.permission:patients.identity.link_emergency');
            Route::post('/temporary-identifications/{codigo}/resolve', [PatientRegistryController::class, 'resolveTemporary'])
                ->middleware('hospital.permission:patients.identity.resolve');
            Route::get('/{paciente}', [PatientRegistryController::class, 'show'])
                ->whereNumber('paciente')
                ->middleware('hospital.permission:patients.view');
            Route::patch('/{paciente}', [PatientRegistryController::class, 'update'])
                ->whereNumber('paciente')
                ->middleware('hospital.permission:patients.update');
            Route::post('/{paciente}/documents/{documento}/verify', [PatientRegistryController::class, 'verifyDocument'])
                ->whereNumber('paciente')
                ->whereNumber('documento')
                ->middleware('hospital.permission:patients.identity.verify');
        });

    Route::prefix('hospitals/{hospital}')
        ->middleware('auth:sanctum')
        ->group(function (): void {
            Route::get('/inpatient-requests', [InpatientController::class, 'requests'])
                ->middleware('hospital.permission:inpatient.manage');
            Route::get('/inpatient-requests/{inpatientRequest}', [InpatientController::class, 'showRequest'])
                ->whereNumber('inpatientRequest')
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/episodes/{episode}/inpatient-requests', [InpatientController::class, 'storeRequest'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/inpatient-requests/{inpatientRequest}/decision', [InpatientController::class, 'decideRequest'])
                ->whereNumber('inpatientRequest')
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/inpatient-requests/{inpatientRequest}/cancel', [InpatientController::class, 'cancelRequest'])
                ->whereNumber('inpatientRequest')
                ->middleware('hospital.permission:inpatient.manage');

            Route::get('/hospitalizations', [InpatientController::class, 'hospitalizations'])
                ->middleware('hospital.permission:inpatient.manage');
            Route::get('/hospitalizations/{hospitalization}', [InpatientController::class, 'showHospitalization'])
                ->whereNumber('hospitalization')
                ->middleware('hospital.permission:inpatient.manage');
            Route::get('/hospitalizations/{hospitalization}/history', [InpatientController::class, 'showHospitalizationHistory'])
                ->whereNumber('hospitalization')
                ->middleware(['hospital.permission:inpatient.manage', 'hospital.permission:clinical.read']);
            Route::post('/hospitalizations/{hospitalization}/bed-assignments', [InpatientController::class, 'assignBed'])
                ->whereNumber('hospitalization')
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/bed-assignments/{assignment}/release', [InpatientController::class, 'releaseBed'])
                ->whereNumber('assignment')
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/hospitalizations/{hospitalization}/transfers', [InpatientController::class, 'storeTransfer'])
                ->whereNumber('hospitalization')
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/inpatient-transfers/{transfer}/accept', [InpatientController::class, 'acceptTransfer'])
                ->whereNumber('transfer')
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/inpatient-transfers/{transfer}/complete', [InpatientController::class, 'completeTransfer'])
                ->whereNumber('transfer')
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/inpatient-transfers/{transfer}/cancel', [InpatientController::class, 'cancelTransfer'])
                ->whereNumber('transfer')
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/hospitalizations/{hospitalization}/discharge', [InpatientController::class, 'discharge'])
                ->whereNumber('hospitalization')
                ->middleware('hospital.permission:inpatient.manage');

            Route::prefix('diagnostics/laboratory')->group(function (): void {
                Route::get('/orders', [DiagnosticController::class, 'laboratoryOrders'])
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::get('/orders/{order}', [DiagnosticController::class, 'laboratoryOrder'])
                    ->whereNumber('order')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::post('/order-items/{item}/receive', [DiagnosticController::class, 'receiveLaboratoryOrder'])
                    ->whereNumber('item')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::post('/orders/{order}/samples', [DiagnosticController::class, 'collectLaboratorySample'])
                    ->whereNumber('order')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::post('/samples/{sample}/receive', [DiagnosticController::class, 'receiveLaboratorySample'])
                    ->whereNumber('sample')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::post('/samples/{sample}/process', [DiagnosticController::class, 'processLaboratorySample'])
                    ->whereNumber('sample')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::post('/samples/{sample}/reject', [DiagnosticController::class, 'rejectLaboratorySample'])
                    ->whereNumber('sample')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::post('/orders/{order}/results', [DiagnosticController::class, 'createLaboratoryResult'])
                    ->whereNumber('order')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::post('/results/{result}/finalize', [DiagnosticController::class, 'finalizeLaboratoryResult'])
                    ->whereNumber('result')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::post('/results/{result}/verify', [DiagnosticController::class, 'verifyLaboratoryResult'])
                    ->whereNumber('result')
                    ->middleware('hospital.permission:diagnostics.laboratory.verify');
                Route::post('/results/{result}/amendments', [DiagnosticController::class, 'amendLaboratoryResult'])
                    ->whereNumber('result')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
                Route::get('/patients/{patient}/history', [DiagnosticController::class, 'laboratoryHistory'])
                    ->whereNumber('patient')
                    ->middleware('hospital.permission:diagnostics.laboratory.manage');
            });

            Route::prefix('diagnostics/imaging')->group(function (): void {
                Route::get('/orders', [DiagnosticController::class, 'imagingOrders'])
                    ->middleware('hospital.permission:diagnostics.imaging.manage');
                Route::get('/orders/{order}', [DiagnosticController::class, 'imagingOrder'])
                    ->whereNumber('order')
                    ->middleware('hospital.permission:diagnostics.imaging.manage');
                Route::post('/order-items/{item}/receive', [DiagnosticController::class, 'receiveImagingOrder'])
                    ->whereNumber('item')
                    ->middleware('hospital.permission:diagnostics.imaging.manage');
                Route::post('/orders/{order}/schedule', [DiagnosticController::class, 'scheduleImagingOrder'])
                    ->whereNumber('order')
                    ->middleware('hospital.permission:diagnostics.imaging.manage');
                Route::post('/orders/{order}/start', [DiagnosticController::class, 'startImagingStudy'])
                    ->whereNumber('order')
                    ->middleware('hospital.permission:diagnostics.imaging.manage');
                Route::post('/orders/{order}/complete', [DiagnosticController::class, 'completeImagingStudy'])
                    ->whereNumber('order')
                    ->middleware('hospital.permission:diagnostics.imaging.manage');
                Route::post('/orders/{order}/reports', [DiagnosticController::class, 'createImagingReport'])
                    ->whereNumber('order')
                    ->middleware('hospital.permission:diagnostics.imaging.manage');
                Route::patch('/reports/{report}', [DiagnosticController::class, 'updateImagingReport'])
                    ->whereNumber('report')
                    ->middleware('hospital.permission:diagnostics.imaging.manage');
                Route::post('/reports/{report}/sign', [DiagnosticController::class, 'signImagingReport'])
                    ->whereNumber('report')
                    ->middleware('hospital.permission:diagnostics.imaging.sign');
                Route::post('/reports/{report}/amendments', [DiagnosticController::class, 'amendImagingReport'])
                    ->whereNumber('report')
                    ->middleware('hospital.permission:diagnostics.imaging.sign');
                Route::get('/patients/{patient}/history', [DiagnosticController::class, 'imagingHistory'])
                    ->whereNumber('patient')
                    ->middleware('hospital.permission:diagnostics.imaging.manage');
            });

            Route::post('/diagnostic-order-items/{item}/files', [DiagnosticController::class, 'uploadFile'])
                ->whereNumber('item')
                ->middleware('hospital.permission:diagnostics.files.manage');
            Route::get('/diagnostic-files/{file}/download', [DiagnosticController::class, 'downloadFile'])
                ->whereNumber('file')
                ->middleware('hospital.permission:diagnostics.files.read')
                ->name('diagnostics.files.download');

            Route::get('/rooms', [InpatientController::class, 'rooms'])
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/rooms', [InpatientController::class, 'storeRoom'])
                ->middleware('hospital.permission:inpatient.manage');
            Route::post('/rooms/{room}/beds', [InpatientController::class, 'storeBed'])
                ->whereNumber('room')
                ->middleware('hospital.permission:inpatient.manage');
            Route::get('/beds', [InpatientController::class, 'beds'])
                ->middleware('hospital.permission:inpatient.manage');
            Route::get('/bed-availability', [InpatientController::class, 'bedAvailability'])
                ->middleware('hospital.permission:inpatient.manage');
            Route::patch('/beds/{bed}/status', [InpatientController::class, 'updateBedStatus'])
                ->whereNumber('bed')
                ->middleware('hospital.permission:inpatient.manage');

            Route::prefix('patients/{patient}/clinical-record')->group(function (): void {
                Route::get('/', [ElectronicHealthRecordController::class, 'showPatient'])
                    ->middleware('hospital.permission:clinical.read');
                Route::post('/antecedents', [ElectronicHealthRecordController::class, 'storeAntecedent'])
                    ->middleware('hospital.permission:clinical.write');
                Route::post('/allergies', [ElectronicHealthRecordController::class, 'storeAllergy'])
                    ->middleware('hospital.permission:clinical.write');
            });

            Route::post('/episodes/{episode}/consultations', [ElectronicHealthRecordController::class, 'storeConsultation'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:clinical.write');
            Route::get('/consultations/{consultation}/notes', [ElectronicHealthRecordController::class, 'notes'])
                ->whereNumber('consultation')
                ->middleware('hospital.permission:clinical.read');
            Route::post('/consultations/{consultation}/notes', [ElectronicHealthRecordController::class, 'storeNote'])
                ->whereNumber('consultation')
                ->middleware('hospital.permission:clinical.write');
            Route::post('/consultations/{consultation}/complete', [ElectronicHealthRecordController::class, 'completeConsultation'])
                ->whereNumber('consultation')
                ->middleware('hospital.permission:clinical.write');
            Route::patch('/clinical-notes/{note}', [ElectronicHealthRecordController::class, 'updateDraftNote'])
                ->whereNumber('note')
                ->middleware('hospital.permission:clinical.write');
            Route::post('/clinical-notes/{note}/sign', [ElectronicHealthRecordController::class, 'signNote'])
                ->whereNumber('note')
                ->middleware('hospital.permission:clinical.write');
            Route::post('/clinical-notes/{note}/amendments', [ElectronicHealthRecordController::class, 'amendNote'])
                ->whereNumber('note')
                ->middleware('hospital.permission:clinical.write');
            Route::post('/consultations/{consultation}/diagnoses', [ElectronicHealthRecordController::class, 'storeDiagnosis'])
                ->whereNumber('consultation')
                ->middleware('hospital.permission:clinical.write');
            Route::post('/consultations/{consultation}/diagnostic-orders', [ElectronicHealthRecordController::class, 'storeOrder'])
                ->whereNumber('consultation')
                ->middleware('hospital.permission:clinical.write');
            Route::post('/consultations/{consultation}/prescriptions', [ElectronicHealthRecordController::class, 'storePrescription'])
                ->whereNumber('consultation')
                ->middleware('hospital.permission:clinical.write');

            Route::prefix('admissions')->group(function (): void {
                Route::post('/', [AdmissionController::class, 'store'])
                    ->middleware('hospital.permission:admissions.manage');
                Route::get('/tickets/{ficha}', [AdmissionController::class, 'showTicket'])
                    ->whereNumber('ficha')
                    ->middleware('hospital.permission:admissions.manage');
                Route::get('/{episode}', [AdmissionController::class, 'show'])
                    ->whereNumber('episode')
                    ->middleware('hospital.permission:admissions.manage');
            });

            Route::prefix('appointments')->group(function (): void {
                Route::get('/availability', [AppointmentController::class, 'availability'])
                    ->middleware('hospital.permission:appointments.manage');
                Route::get('/', [AppointmentController::class, 'index'])
                    ->middleware('hospital.permission:appointments.manage');
                Route::post('/', [AppointmentController::class, 'store'])
                    ->middleware('hospital.permission:appointments.manage');
                Route::get('/{appointment}', [AppointmentController::class, 'show'])
                    ->whereNumber('appointment')
                    ->middleware('hospital.permission:appointments.manage');
                Route::post('/{appointment}/confirm', [AppointmentController::class, 'confirm'])
                    ->whereNumber('appointment')
                    ->middleware('hospital.permission:appointments.manage');
                Route::post('/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])
                    ->whereNumber('appointment')
                    ->middleware('hospital.permission:appointments.manage');
                Route::post('/{appointment}/cancel', [AppointmentController::class, 'cancel'])
                    ->whereNumber('appointment')
                    ->middleware('hospital.permission:appointments.manage');
                Route::post('/{appointment}/arrival', [AppointmentController::class, 'arrive'])
                    ->whereNumber('appointment')
                    ->middleware('hospital.permission:admissions.manage');
                Route::post('/{appointment}/attendance', [AppointmentController::class, 'attended'])
                    ->whereNumber('appointment')
                    ->middleware('hospital.permission:appointments.manage');
                Route::post('/{appointment}/no-show', [AppointmentController::class, 'noShow'])
                    ->whereNumber('appointment')
                    ->middleware('hospital.permission:appointments.manage');
            });

            Route::get('/waiting-screen', [TurnController::class, 'waiting'])
                ->middleware('hospital.permission:turns.display');
            Route::get('/turns/{turn}', [TurnController::class, 'show'])
                ->whereNumber('turn')
                ->middleware('hospital.permission:turns.manage');
            Route::post('/turns/{turn}/call', [TurnController::class, 'call'])
                ->whereNumber('turn')
                ->middleware('hospital.permission:turns.manage');
            Route::post('/turns/{turn}/start', [TurnController::class, 'start'])
                ->whereNumber('turn')
                ->middleware('hospital.permission:turns.manage');
            Route::post('/turns/{turn}/complete', [TurnController::class, 'complete'])
                ->whereNumber('turn')
                ->middleware('hospital.permission:turns.manage');
            Route::post('/turns/{turn}/cancel', [TurnController::class, 'cancel'])
                ->whereNumber('turn')
                ->middleware('hospital.permission:turns.manage');
            Route::post('/turns/{turn}/no-show', [TurnController::class, 'noShow'])
                ->whereNumber('turn')
                ->middleware('hospital.permission:turns.manage');
            Route::patch('/turns/{turn}/priority', [TurnController::class, 'priority'])
                ->whereNumber('turn')
                ->middleware('hospital.permission:turns.priority.manage');

            Route::prefix('triage')->group(function (): void {
                Route::get('/protocols', [TriageController::class, 'protocols'])
                    ->middleware('hospital.permission:triage.read');
                Route::post('/protocols', [TriageController::class, 'storeProtocol'])
                    ->middleware('hospital.permission:triage.protocol.manage');
                Route::post('/protocols/{protocol}/activate', [TriageController::class, 'activateProtocol'])
                    ->whereNumber('protocol')
                    ->middleware('hospital.permission:triage.protocol.manage');
                Route::get('/{triage}', [TriageController::class, 'show'])
                    ->whereNumber('triage')
                    ->middleware('hospital.permission:triage.read');
                Route::get('/{triage}/priority-history', [TriageController::class, 'priorityHistory'])
                    ->whereNumber('triage')
                    ->middleware('hospital.permission:triage.read');
                Route::patch('/{triage}/priority', [TriageController::class, 'changePriority'])
                    ->whereNumber('triage')
                    ->middleware('hospital.permission:triage.manage');
                Route::post('/{triage}/complete', [TriageController::class, 'complete'])
                    ->whereNumber('triage')
                    ->middleware('hospital.permission:triage.manage');
                Route::post('/{triage}/cancel', [TriageController::class, 'cancel'])
                    ->whereNumber('triage')
                    ->middleware('hospital.permission:triage.manage');
            });

            Route::get('/episodes/{episode}/triage', [TriageController::class, 'history'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:triage.read');
            Route::post('/episodes/{episode}/triage', [TriageController::class, 'store'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:triage.manage');
            Route::get('/episodes/{episode}/vital-signs', [VitalSignController::class, 'index'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:clinical.read');
            Route::post('/episodes/{episode}/vital-signs', [VitalSignController::class, 'store'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:nursing.manage');

            Route::get('/episodes/{episode}/nursing-records', [NursingController::class, 'records'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:nursing.read');
            Route::post('/episodes/{episode}/nursing-records', [NursingController::class, 'storeRecord'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:nursing.manage');
            Route::patch('/nursing-records/{record}/note', [NursingController::class, 'updateNote'])
                ->whereNumber('record')
                ->middleware('hospital.permission:nursing.manage');
            Route::get('/episodes/{episode}/care-plans', [NursingController::class, 'carePlans'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:nursing.read');
            Route::post('/episodes/{episode}/care-plans', [NursingController::class, 'storeCarePlan'])
                ->whereNumber('episode')
                ->middleware('hospital.permission:nursing.manage');
            Route::post('/care-plans/{plan}/items', [NursingController::class, 'storeCarePlanItem'])
                ->whereNumber('plan')
                ->middleware('hospital.permission:nursing.manage');
            Route::post('/care-plans/{plan}/close', [NursingController::class, 'closeCarePlan'])
                ->whereNumber('plan')
                ->middleware('hospital.permission:nursing.manage');
            Route::post('/care-plan-items/{item}/transition', [NursingController::class, 'transitionCarePlanItem'])
                ->whereNumber('item')
                ->middleware('hospital.permission:nursing.manage');

            Route::get('/emergencies', [EmergencyController::class, 'index'])
                ->middleware('hospital.permission:emergencies.read');
            Route::get('/emergencies/{emergency}', [EmergencyController::class, 'show'])
                ->whereNumber('emergency')
                ->middleware('hospital.permission:emergencies.read');
            Route::get('/emergencies/{emergency}/history', [EmergencyController::class, 'history'])
                ->whereNumber('emergency')
                ->middleware('hospital.permission:emergencies.read');
            Route::get('/emergencies/{emergency}/evaluations', [EmergencyController::class, 'evaluations'])
                ->whereNumber('emergency')
                ->middleware('hospital.permission:emergencies.read');
            Route::post('/emergencies/{emergency}/evaluations', [EmergencyController::class, 'storeEvaluation'])
                ->whereNumber('emergency')
                ->middleware('hospital.permission:emergencies.manage');
            Route::post('/emergencies/{emergency}/status', [EmergencyController::class, 'transition'])
                ->whereNumber('emergency')
                ->middleware('hospital.permission:emergencies.manage');
            Route::patch('/emergencies/{emergency}/assignment', [EmergencyController::class, 'assign'])
                ->whereNumber('emergency')
                ->middleware('hospital.permission:emergencies.manage');
            Route::post('/emergencies/{emergency}/transfers', [EmergencyController::class, 'transfer'])
                ->whereNumber('emergency')
                ->middleware('hospital.permission:emergencies.manage');

            Route::get('/clinical/alerts', [ClinicalAlertController::class, 'index'])
                ->middleware('hospital.permission:clinical.alerts.read');
        });
});
