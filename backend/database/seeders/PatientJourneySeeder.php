<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\Cama;
use App\Domain\Administration\Models\Enfermero;
use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Administration\Models\Sede;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Enums\EpisodioTipo;
use App\Domain\Admissions\Models\Cita;
use App\Domain\Admissions\Models\ColaAtencion;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Admissions\Models\EstadoAtencion;
use App\Domain\Admissions\Models\Ficha;
use App\Domain\Admissions\Models\PantallaDigital;
use App\Domain\Admissions\Models\Turno;
use App\Domain\Admissions\Models\TurnoLlamado;
use App\Domain\Admissions\Services\RegistrarLlegadaService;
use App\Domain\Audit\Models\Notificacion;
use App\Domain\Audit\Models\NotificacionUsuario;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Clinical\Models\Diagnostico;
use App\Domain\Clinical\Models\RegistroEnfermeria;
use App\Domain\Clinical\Models\Triaje;
use App\Domain\Diagnostics\Models\CatalogoEstudio;
use App\Domain\Diagnostics\Models\MuestraLaboratorio;
use App\Domain\Diagnostics\Models\OrdenImagen;
use App\Domain\Diagnostics\Models\OrdenLaboratorio;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Diagnostics\Models\OrdenMedicaItem;
use App\Domain\Diagnostics\Models\ResultadoImagen;
use App\Domain\Diagnostics\Models\ResultadoLaboratorio;
use App\Domain\Emergency\Models\AsignacionCama;
use App\Domain\Emergency\Models\EmergenciaEvaluacion;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\Emergency\Models\Hospitalizacion;
use App\Domain\Emergency\Models\IngresoHospitalario;
use App\Domain\Finance\Models\Caja;
use App\Domain\Finance\Models\Factura;
use App\Domain\Finance\Models\FacturaItem;
use App\Domain\Finance\Models\MovimientoCaja;
use App\Domain\Finance\Models\Pago;
use App\Domain\Finance\Models\ServicioTarifa;
use App\Domain\PatientRegistry\Models\CatalogoDiagnostico;
use App\Domain\PatientRegistry\Models\HistoriaClinica;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\PatientRegistry\Models\PacienteDocumento;
use App\Domain\Pharmacy\Models\Dispensacion;
use App\Domain\Pharmacy\Models\DispensacionItem;
use App\Domain\Pharmacy\Models\LoteMedicamento;
use App\Domain\Pharmacy\Models\MovimientoInventario;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use App\Domain\Pharmacy\Models\Receta;
use App\Domain\Pharmacy\Models\RecetaItem;
use App\Models\User;

class PatientJourneySeeder extends DemoSeeder
{
    public function run(): void
    {
        $this->ensureNotProduction();

        $site = Sede::query()->where('codigo', 'HX-DEMO')->firstOrFail();
        $doctorStaff = PersonalHospitalario::query()->where('hospital_id', $site->getKey())
            ->where('codigo_empleado', 'DEMO-EMP-002')->firstOrFail();
        $nurseStaff = PersonalHospitalario::query()->where('hospital_id', $site->getKey())
            ->where('codigo_empleado', 'DEMO-EMP-003')->firstOrFail();
        $doctor = Medico::query()->where('hospital_id', $site->getKey())
            ->where('personal_hospitalario_id', $doctorStaff->getKey())->firstOrFail();
        $nurse = Enfermero::query()->where('hospital_id', $site->getKey())
            ->where('personal_hospitalario_id', $nurseStaff->getKey())->firstOrFail();
        $doctorUser = User::query()->findOrFail($doctorStaff->user_id);
        $portalUser = User::query()->where('email', 'demo.paciente@hospital-x.example.test')->firstOrFail();

        $patient = $this->upsertRecord(Paciente::class, ['codigo_paciente' => 'HX-DEMO-PAC-0001'], [
            'user_id' => $portalUser->getKey(),
            'nombres' => 'Paciente',
            'apellidos' => 'Demostración',
            'segundo_apellido' => 'Ficticia',
            'fecha_nacimiento' => '2000-01-01',
            'sexo' => 'desconocido',
            'nacionalidad' => 'ZZ',
            'estado_identidad' => 'no_verificada',
            'estado' => 'activo',
            'fusionado_en_paciente_id' => null,
        ]);

        $this->upsertRecord(PacienteDocumento::class, [
            'tipo_documento' => 'otro',
            'pais_emisor' => 'ZZ',
            'numero_documento' => 'HX-DEMO-DOC-0001',
            'complemento' => null,
        ], [
            'paciente_id' => $patient->getKey(),
            'es_principal' => true,
            'activo' => true,
        ]);

        $this->upsertRecord(HistoriaClinica::class, ['paciente_id' => $patient->getKey()], [
            'numero_historia' => 'HX-DEMO-HC-0001',
            'estado' => 'activa',
        ]);

        $emergencyService = ServicioHospitalario::query()
            ->where('hospital_id', $site->getKey())->where('codigo', 'EMERGENCIA')->firstOrFail();
        $queue = ColaAtencion::query()->where('hospital_id', $site->getKey())->where('codigo', 'EMG')->firstOrFail();
        $appointment = $this->firstOrCreateRecord(Cita::class, [
            'hospital_id' => $site->getKey(),
            'paciente_id' => $patient->getKey(),
            'motivo' => 'HX-DEMO-FLOW-0001',
        ], [
            'medico_id' => $doctor->getKey(),
            'servicio_hospitalario_id' => $emergencyService->getKey(),
            'registrado_por_user_id' => $doctorUser->getKey(),
            'inicia_en' => now()->subMinutes(30),
            'termina_en' => now()->addMinutes(30),
            'estado' => 'programada',
            'observaciones' => 'Cita ficticia de demostración.',
        ]);

        $episode = EpisodioClinico::query()->where('hospital_id', $site->getKey())
            ->where('cita_id', $appointment->getKey())->first();

        if ($episode === null) {
            $ficha = app(RegistrarLlegadaService::class)->registrar(
                (int) $site->getKey(),
                (int) $patient->getKey(),
                (int) $queue->getKey(),
                (int) $appointment->getKey(),
                (int) $doctorUser->getKey(),
                EpisodioTipo::Emergencia,
                'Recorrido ficticio para validar el entorno de demostración.',
            );
            $episode = $ficha->episodio;
        }

        $ficha = Ficha::query()->where('episodio_clinico_id', $episode->getKey())->firstOrFail();
        $now = now();
        $turn = $ficha->turnos()->firstOrFail();
        $screen = PantallaDigital::query()->where('hospital_id', $site->getKey())
            ->where('codigo', 'PANTALLA-DEMO')->firstOrFail();
        $completedQueueState = EstadoAtencion::query()->where('codigo', 'completed')->firstOrFail();

        $this->firstOrCreateRecord(TurnoLlamado::class, [
            'turno_id' => $turn->getKey(),
            'secuencia' => 1,
        ], [
            'hospital_id' => $site->getKey(),
            'pantalla_digital_id' => $screen->getKey(),
            'llamado_por_user_id' => $doctorUser->getKey(),
            'resultado' => 'anunciado',
            'llamado_en' => $now,
        ]);

        $this->upsertRecord(Turno::class, ['id' => $turn->getKey()], [
            'estado_atencion_id' => $completedQueueState->getKey(),
            'iniciado_en' => $now,
            'finalizado_en' => $now,
        ]);
        $this->upsertRecord(Ficha::class, ['id' => $ficha->getKey()], [
            'estado' => 'en_atencion',
        ]);

        $emergency = $this->upsertRecord(EmergenciaIngreso::class, [
            'hospital_id' => $site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
        ], [
            'registrado_por_user_id' => $doctorUser->getKey(),
            'modo_llegada' => 'otro',
            'procedencia' => 'Circuito ficticio de demostración',
            'estado' => 'admitido',
            'llegada_en' => $now,
            'registrado_en' => $now,
        ]);

        $this->upsertRecord(Triaje::class, [
            'hospital_id' => $site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
        ], [
            'enfermero_id' => $nurse->getKey(),
            'registrado_por_user_id' => $nurseStaff->user_id,
            'nivel_prioridad' => 5,
            'motivo_consulta' => 'Registro sintético para pruebas; sin valor clínico.',
            'evaluacion' => 'Evaluación ficticia de demostración.',
            'estado' => 'completado',
            'evaluado_en' => $now,
        ]);

        $this->upsertRecord(RegistroEnfermeria::class, [
            'hospital_id' => $site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'tipo' => 'observacion',
        ], [
            'enfermero_id' => $nurse->getKey(),
            'registrado_por_user_id' => $nurseStaff->user_id,
            'nota' => 'Nota ficticia de demostración; no representa atención real.',
            'registrado_en' => $now,
        ]);

        $consultation = $this->upsertRecord(ConsultaMedica::class, [
            'hospital_id' => $site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'medico_id' => $doctor->getKey(),
            'tipo' => 'emergencia',
        ], [
            'especialidad_id' => null,
            'servicio_hospitalario_id' => $emergencyService->getKey(),
            'estado' => 'completada',
            'motivo_consulta' => 'Consulta ficticia para pruebas del sistema.',
            'iniciada_en' => $now->copy()->subMinutes(5),
            'finalizada_en' => $now,
        ]);

        $diagnosisCatalog = CatalogoDiagnostico::query()
            ->where('sistema_codificacion', 'hospital-x-demo')->where('codigo', 'DEMO-DX-001')->firstOrFail();
        $this->upsertRecord(Diagnostico::class, [
            'hospital_id' => $site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'consulta_medica_id' => $consultation->getKey(),
            'catalogo_diagnostico_id' => $diagnosisCatalog->getKey(),
        ], [
            'registrado_por_user_id' => $doctorUser->getKey(),
            'es_principal' => true,
            'certeza' => 'presuntivo',
            'observaciones' => 'Diagnóstico ficticio de demostración; sin validez clínica.',
            'registrado_en' => $now,
        ]);

        $evaluation = $this->upsertRecord(EmergenciaEvaluacion::class, [
            'hospital_id' => $site->getKey(),
            'emergencia_ingreso_id' => $emergency->getKey(),
            'tipo' => 'primaria',
        ], [
            'episodio_clinico_id' => $episode->getKey(),
            'consulta_medica_id' => $consultation->getKey(),
            'evaluado_por_medico_id' => $doctor->getKey(),
            'prioridad' => 'no_urgente',
            'hallazgos' => 'Hallazgos ficticios de demostración; no clínicos.',
            'evaluado_en' => $now,
        ]);

        $admission = $this->upsertRecord(IngresoHospitalario::class, [
            'hospital_id' => $site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'evaluacion_emergencia_id' => $evaluation->getKey(),
        ], [
            'solicitado_por_user_id' => $doctorUser->getKey(),
            'decidido_por_user_id' => $doctorUser->getKey(),
            'estado' => 'aceptado',
            'motivo' => 'Solicitud sintética de internación para pruebas.',
            'solicitado_en' => $now,
            'decidido_en' => $now,
        ]);

        $stay = $this->upsertRecord(Hospitalizacion::class, [
            'ingreso_hospitalario_id' => $admission->getKey(),
        ], [
            'hospital_id' => $site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'estado' => 'admitida',
            'admitido_en' => $now,
            'alta_en' => null,
        ]);

        $bed = Cama::query()->where('hospital_id', $site->getKey())->where('codigo', 'CAMA-DEMO')->firstOrFail();
        $assignment = AsignacionCama::query()->where('hospital_id', $site->getKey())
            ->where('hospitalizacion_id', $stay->getKey())->whereNull('liberada_en')->first();
        if ($assignment === null) {
            $this->firstOrCreateRecord(AsignacionCama::class, [
                'hospital_id' => $site->getKey(),
                'hospitalizacion_id' => $stay->getKey(),
            ], [
                'cama_id' => $bed->getKey(),
                'asignada_por_user_id' => $doctorUser->getKey(),
                'asignada_en' => $now,
            ]);
        }

        $order = $this->upsertRecord(OrdenMedica::class, [
            'hospital_id' => $site->getKey(),
            'codigo_orden' => 'HX-DEMO-ORD-0001',
        ], [
            'episodio_clinico_id' => $episode->getKey(),
            'consulta_medica_id' => $consultation->getKey(),
            'medico_ordenante_id' => $doctor->getKey(),
            'prioridad' => 'rutina',
            'estado' => 'ordenada',
            'ordenada_en' => $now,
            'indicaciones' => 'Orden ficticia para pruebas de integración.',
        ]);

        $labStudy = CatalogoEstudio::query()
            ->where('sistema_codificacion', 'hospital-x-demo')->where('codigo', 'DEMO-LAB-001')->firstOrFail();
        $imageStudy = CatalogoEstudio::query()
            ->where('sistema_codificacion', 'hospital-x-demo')->where('codigo', 'DEMO-IMG-001')->firstOrFail();

        $labItem = $this->upsertRecord(OrdenMedicaItem::class, [
            'hospital_id' => $site->getKey(),
            'orden_medica_id' => $order->getKey(),
            'estudio_id' => $labStudy->getKey(),
        ], [
            'estado' => 'completado',
            'indicaciones' => 'Estudio sintético; no es una prueba clínica.',
        ]);

        $imageItem = $this->upsertRecord(OrdenMedicaItem::class, [
            'hospital_id' => $site->getKey(),
            'orden_medica_id' => $order->getKey(),
            'estudio_id' => $imageStudy->getKey(),
        ], [
            'estado' => 'completado',
            'indicaciones' => 'Estudio sintético; no es un examen clínico.',
        ]);

        $labOrder = $this->upsertRecord(OrdenLaboratorio::class, [
            'orden_medica_item_id' => $labItem->getKey(),
        ], [
            'hospital_id' => $site->getKey(),
            'estado' => 'verificada',
            'ayuno_requerido' => false,
            'observaciones' => 'Datos ficticios de demostración.',
            'recolectada_en' => $now,
            'resultada_en' => $now,
            'verificada_en' => $now,
        ]);

        $sample = $this->upsertRecord(MuestraLaboratorio::class, [
            'hospital_id' => $site->getKey(),
            'codigo_barras' => 'HX-DEMO-SAMPLE-0001',
        ], [
            'orden_laboratorio_id' => $labOrder->getKey(),
            'recolectada_por_personal_id' => $nurseStaff->getKey(),
            'tipo_muestra' => 'muestra ficticia',
            'estado' => 'procesada',
            'recolectada_en' => $now,
            'recibida_en' => $now,
        ]);

        $this->upsertRecord(ResultadoLaboratorio::class, [
            'hospital_id' => $site->getKey(),
            'orden_laboratorio_id' => $labOrder->getKey(),
            'analito' => 'DEMO-SIN-VALOR-CLINICO',
        ], [
            'muestra_id' => $sample->getKey(),
            'verificado_por_user_id' => User::query()->where('email', 'demo.laboratorio@hospital-x.example.test')->value('id'),
            'valor_numerico' => null,
            'valor_textual' => 'Resultado sintético; no usar para decisiones clínicas.',
            'unidad' => null,
            'referencia' => null,
            'anormalidad' => 'no_aplica',
            'estado' => 'verificado',
            'resultado_en' => $now,
            'verificado_en' => $now,
            'comentario' => 'Dato ficticio de prueba, sin interpretación clínica.',
        ]);

        $imageOrder = $this->upsertRecord(OrdenImagen::class, [
            'orden_medica_item_id' => $imageItem->getKey(),
        ], [
            'hospital_id' => $site->getKey(),
            'modalidad' => 'DEMO',
            'estado' => 'informada',
            'programada_en' => $now,
            'realizada_en' => $now,
        ]);

        $this->upsertRecord(ResultadoImagen::class, [
            'orden_imagen_id' => $imageOrder->getKey(),
        ], [
            'hospital_id' => $site->getKey(),
            'radiologo_medico_id' => $doctor->getKey(),
            'hallazgos' => 'Descripción ficticia de demostración; sin hallazgos clínicos.',
            'impresion_diagnostica' => 'Informe sintético sin valor diagnóstico.',
            'estado' => 'firmado',
            'informado_en' => $now,
            'firmado_en' => $now,
        ]);

        $presentation = PresentacionMedicamento::query()
            ->whereHas('medicamento', fn ($query) => $query->where('codigo', 'DEMO-MED-001'))
            ->firstOrFail();
        $prescription = $this->upsertRecord(Receta::class, [
            'hospital_id' => $site->getKey(),
            'consulta_medica_id' => $consultation->getKey(),
            'medico_prescriptor_id' => $doctor->getKey(),
        ], [
            'estado' => 'firmada',
            'emitida_en' => $now,
            'firmada_en' => $now,
            'indicaciones_generales' => 'Receta ficticia; no dispensar ni utilizar.',
        ]);

        $prescriptionItem = $this->upsertRecord(RecetaItem::class, [
            'hospital_id' => $site->getKey(),
            'receta_id' => $prescription->getKey(),
            'presentacion_medicamento_id' => $presentation->getKey(),
        ], [
            'dosis' => 1,
            'unidad_dosis' => 'unidad de prueba',
            'via_administracion' => 'no_aplica',
            'frecuencia' => 'simulada',
            'duracion_dias' => 1,
            'cantidad_prescrita' => 1,
            'indicaciones' => 'Dato ficticio de prueba; no usar.',
        ]);

        $lot = $this->upsertRecord(LoteMedicamento::class, [
            'hospital_id' => $site->getKey(),
            'presentacion_medicamento_id' => $presentation->getKey(),
            'numero_lote' => 'HX-DEMO-LOT-0001',
        ], [
            'compra_item_id' => null,
            'fecha_vencimiento' => now()->addYears(5)->toDateString(),
            'estado' => 'disponible',
        ]);

        $dispensation = $this->upsertRecord(Dispensacion::class, [
            'hospital_id' => $site->getKey(),
            'receta_id' => $prescription->getKey(),
        ], [
            'dispensado_por_personal_id' => PersonalHospitalario::query()
                ->where('hospital_id', $site->getKey())->where('codigo_empleado', 'DEMO-EMP-006')->value('id'),
            'estado' => 'completada',
            'dispensada_en' => $now,
            'observaciones' => 'Dispensación ficticia para pruebas; producto no real.',
        ]);

        $dispensationItem = $this->upsertRecord(DispensacionItem::class, [
            'hospital_id' => $site->getKey(),
            'dispensacion_id' => $dispensation->getKey(),
            'receta_id' => $prescription->getKey(),
            'receta_item_id' => $prescriptionItem->getKey(),
            'presentacion_medicamento_id' => $presentation->getKey(),
            'lote_medicamento_id' => $lot->getKey(),
        ], [
            'cantidad' => 1,
            'costo_unitario' => 0,
        ]);

        $this->firstOrCreateRecord(MovimientoInventario::class, [
            'hospital_id' => $site->getKey(),
            'lote_medicamento_id' => $lot->getKey(),
            'referencia' => 'HX-DEMO-STOCK-0001',
        ], [
            'presentacion_medicamento_id' => $presentation->getKey(),
            'compra_item_id' => null,
            'dispensacion_item_id' => null,
            'registrado_por_user_id' => null,
            'tipo' => 'ajuste',
            'direccion' => 'entrada',
            'cantidad' => 2,
            'costo_unitario' => 0,
            'movido_en' => $now,
        ]);

        $this->firstOrCreateRecord(MovimientoInventario::class, [
            'hospital_id' => $site->getKey(),
            'lote_medicamento_id' => $lot->getKey(),
            'referencia' => 'HX-DEMO-DISPENSE-0001',
        ], [
            'presentacion_medicamento_id' => $presentation->getKey(),
            'compra_item_id' => null,
            'dispensacion_item_id' => $dispensationItem->getKey(),
            'registrado_por_user_id' => null,
            'tipo' => 'dispensacion',
            'direccion' => 'salida',
            'cantidad' => 1,
            'costo_unitario' => 0,
            'movido_en' => $now,
        ]);

        $tariff = ServicioTarifa::query()->where('hospital_id', $site->getKey())
            ->where('codigo_tarifa', 'DEMO-CONSULTA-001')->firstOrFail();
        $invoice = $this->upsertRecord(Factura::class, [
            'hospital_id' => $site->getKey(),
            'numero_factura' => 'HX-DEMO-FACT-0001',
        ], [
            'paciente_id' => $patient->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'convenio_id' => null,
            'emitida_por_user_id' => User::query()->where('email', 'demo.caja@hospital-x.example.test')->value('id'),
            'estado' => 'pagada',
            'moneda' => 'BOB',
            'subtotal' => 1,
            'descuento_total' => 0,
            'impuesto_total' => 0,
            'total' => 1,
            'emitida_en' => $now,
            'anulada_en' => null,
            'motivo_anulacion' => null,
        ]);

        $this->upsertRecord(FacturaItem::class, [
            'hospital_id' => $site->getKey(),
            'factura_id' => $invoice->getKey(),
            'servicio_tarifa_id' => $tariff->getKey(),
        ], [
            'orden_medica_item_id' => null,
            'descripcion' => 'Cargo ficticio de demostración',
            'cantidad' => 1,
            'precio_unitario' => 1,
            'descuento' => 0,
            'impuesto' => 0,
            'estado' => 'activo',
        ]);

        $payment = $this->upsertRecord(Pago::class, [
            'hospital_id' => $site->getKey(),
            'factura_id' => $invoice->getKey(),
            'referencia' => 'HX-DEMO-PAGO-0001',
        ], [
            'recibido_por_user_id' => User::query()->where('email', 'demo.caja@hospital-x.example.test')->value('id'),
            'metodo' => 'efectivo',
            'estado' => 'confirmado',
            'monto' => 1,
            'moneda' => 'BOB',
            'confirmado_en' => $now,
            'reembolsado_en' => null,
        ]);

        $cashbox = Caja::query()->where('hospital_id', $site->getKey())->where('codigo', 'CAJA-DEMO')->firstOrFail();
        $this->upsertRecord(MovimientoCaja::class, [
            'hospital_id' => $site->getKey(),
            'llave_idempotencia' => 'HX-DEMO-CASH-0001',
        ], [
            'caja_id' => $cashbox->getKey(),
            'pago_id' => $payment->getKey(),
            'registrado_por_user_id' => User::query()->where('email', 'demo.caja@hospital-x.example.test')->value('id'),
            'tipo' => 'ingreso',
            'monto' => 1,
            'moneda' => 'BOB',
            'descripcion' => 'Movimiento ficticio de caja.',
            'ocurrido_en' => $now,
        ]);

        $notification = $this->upsertRecord(Notificacion::class, [
            'hospital_id' => $site->getKey(),
            'tipo_evento' => 'demo.patient-flow',
            'titulo' => 'Recorrido ficticio completado',
        ], [
            'creado_por_user_id' => $doctorUser->getKey(),
            'contenido' => 'Notificación de prueba; no corresponde a una atención real.',
            'carga_util' => ['demo' => true, 'patient_code' => $patient->codigo_paciente],
            'programada_en' => null,
            'creada_en' => $now,
        ]);

        $this->upsertRecord(NotificacionUsuario::class, [
            'notificacion_id' => $notification->getKey(),
            'user_id' => $portalUser->getKey(),
            'canal' => 'portal',
        ], [
            'estado' => 'pendiente',
            'intentos' => 0,
            'referencia_proveedor' => null,
            'enviada_en' => null,
            'leida_en' => null,
            'error' => null,
        ]);
    }
}
