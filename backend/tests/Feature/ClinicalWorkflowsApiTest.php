<?php

namespace Tests\Feature;

use App\Domain\Administration\Models\Enfermero;
use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Administration\Models\Sede;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Audit\Models\AccesoHistorialLog;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Clinical\Models\PlanCuidadosItem;
use App\Domain\Clinical\Models\RegistroEnfermeria;
use App\Domain\Clinical\Models\SignoVital;
use App\Domain\Clinical\Models\Triaje;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\PatientRegistry\Models\PacienteIdentificacionTemporal;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use App\Domain\Pharmacy\Models\Receta;
use App\Domain\Pharmacy\Models\RecetaItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClinicalWorkflowsApiTest extends TestCase
{
    use DatabaseTransactions;

    private Sede $site;

    private User $nurseUser;

    private PersonalHospitalario $nurseStaff;

    private Enfermero $nurse;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Clinical workflow integration tests require PostgreSQL.');
        }

        $this->site = Sede::factory()->create();
        $this->nurseUser = User::factory()->create();
        $this->grantPermissions($this->nurseUser, [
            'triage.read',
            'triage.manage',
            'triage.protocol.manage',
            'clinical.read',
            'clinical.alerts.read',
            'nursing.read',
            'nursing.manage',
            'emergencies.read',
            'emergencies.manage',
        ]);
        $this->nurseStaff = PersonalHospitalario::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'user_id' => $this->nurseUser->getKey(),
        ]);
        $this->nurse = Enfermero::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'personal_hospitalario_id' => $this->nurseStaff->getKey(),
        ]);
        Sanctum::actingAs($this->nurseUser);
    }

    public function test_triage_uses_configured_protocol_for_temporary_identity_and_audits_priority_history(): void
    {
        $this->activateProtocol(['frecuencia_cardiaca', 'temperatura']);
        [$episode, $emergency] = $this->createEpisodeWithEmergency(true);
        $temporary = PacienteIdentificacionTemporal::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => $episode->paciente_id,
            'emergencia_ingreso_id' => $emergency->getKey(),
        ]);
        $payload = [
            'nivel_prioridad' => 3,
            'motivo_consulta' => 'Motivo ficticio de evaluación.',
            'evaluacion' => 'Observación sintética para pruebas.',
            'signos_vitales' => [
                ['tipo' => 'frecuencia_cardiaca', 'valor' => 72, 'unidad' => 'lpm'],
                ['tipo' => 'temperatura', 'valor' => 36.5, 'unidad' => 'C'],
            ],
        ];
        $key = (string) Str::uuid();

        $first = $this->postJson($this->url('/episodes/'.$episode->getKey().'/triage'), $payload, [
            'Idempotency-Key' => $key,
        ])->assertCreated()
            ->assertJsonPath('data.estado', 'pendiente')
            ->assertJsonPath('data.protocolo.version', '1.0')
            ->assertJsonPath('data.prioridad_nombre', 'Categoría sintética 3')
            ->assertJsonPath('data.paciente.estado_identidad', 'temporal');
        $retry = $this->postJson($this->url('/episodes/'.$episode->getKey().'/triage'), $payload, [
            'Idempotency-Key' => $key,
        ])->assertCreated();

        $this->assertSame($first->json('data.id'), $retry->json('data.id'));
        $this->assertSame(1, Triaje::query()->where('episodio_clinico_id', $episode->getKey())->count());
        $this->assertSame(2, SignoVital::query()->where('triaje_id', $first->json('data.id'))->count());
        $this->assertSame('triaje', $emergency->fresh()->estado->value);
        $this->assertDatabaseHas('emergencias_eventos', [
            'emergencia_ingreso_id' => $emergency->getKey(),
            'estado_anterior' => 'registrado',
            'estado_nuevo' => 'triaje',
        ]);
        $this->assertDatabaseHas('pacientes_identificaciones_temporales', [
            'id' => $temporary->getKey(),
            'emergencia_ingreso_id' => $emergency->getKey(),
        ]);
        $vitalPayload = [
            'origen_tipo' => 'triaje',
            'origen_id' => $first->json('data.id'),
            'tipo' => 'saturacion_oxigeno',
            'valor' => 98,
            'unidad' => '%',
        ];
        $vitalKey = (string) Str::uuid();
        $this->postJson($this->url('/episodes/'.$episode->getKey().'/vital-signs'), $vitalPayload, [
            'Idempotency-Key' => $vitalKey,
        ])->assertCreated();
        $this->postJson($this->url('/episodes/'.$episode->getKey().'/vital-signs'), $vitalPayload, [
            'Idempotency-Key' => $vitalKey,
        ])->assertCreated();
        $this->assertSame(3, SignoVital::query()->where('triaje_id', $first->json('data.id'))->count());

        $this->postJson($this->url('/episodes/'.$episode->getKey().'/triage'), [
            ...$payload,
            'nivel_prioridad' => 2,
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(409)
            ->assertJsonPath('error', 'triage_pending_exists');

        $this->patchJson($this->url('/triage/'.$first->json('data.id').'/priority'), [
            'nivel_prioridad' => 2,
            'justificacion' => 'Reevaluación documentada de prueba.',
        ])->assertOk()->assertJsonPath('data.nivel_prioridad', 2);
        $this->getJson($this->url('/triage/'.$first->json('data.id').'/priority-history'))
            ->assertOk()
            ->assertJsonPath('data.0.nivel_anterior', 3)
            ->assertJsonPath('data.0.nivel_nuevo', 2)
            ->assertJsonPath('data.0.justificacion', 'Reevaluación documentada de prueba.');

        $this->postJson($this->url('/triage/'.$first->json('data.id').'/complete'))
            ->assertOk()
            ->assertJsonPath('data.estado', 'completado');
        $this->getJson($this->url('/episodes/'.$episode->getKey().'/triage'))
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'triage_priority_changed',
            'entidad_id' => $first->json('data.id'),
        ]);
        $this->assertGreaterThanOrEqual(1, AccesoHistorialLog::query()
            ->where('hospital_id', $this->site->getKey())
            ->where('paciente_id', $episode->paciente_id)
            ->count());
    }

    public function test_triage_requires_an_institutional_protocol_and_rejects_invalid_vital_values(): void
    {
        [$episode] = $this->createEpisodeWithEmergency();
        $payload = [
            'nivel_prioridad' => 1,
            'motivo_consulta' => 'Motivo sintético.',
        ];

        $this->postJson($this->url('/episodes/'.$episode->getKey().'/triage'), $payload, [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertStatus(409)->assertJsonPath('error', 'triage_protocol_not_configured');
        $this->assertSame(0, Triaje::query()->where('episodio_clinico_id', $episode->getKey())->count());

        $this->activateProtocol(['frecuencia_cardiaca']);
        $this->postJson($this->url('/episodes/'.$episode->getKey().'/triage'), [
            ...$payload,
            'signos_vitales' => [
                ['tipo' => 'frecuencia_cardiaca', 'valor' => -1, 'unidad' => 'lpm'],
            ],
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signos_vitales.0.valor']);
    }

    public function test_nursing_assessments_procedures_notes_care_activity_states_and_audit(): void
    {
        $episode = $this->createEpisode();
        $assessmentPayload = [
            'tipo' => 'valoracion',
            'nota' => 'Nota de enfermería ficticia.',
            'valoracion' => [
                'nivel_consciencia' => 'alerta',
                'riesgo_caida' => 'no_evaluado',
                'movilidad' => 'independiente',
                'observaciones' => 'Observación sintética.',
            ],
            'signos_vitales' => [
                ['tipo' => 'frecuencia_respiratoria', 'valor' => 16, 'unidad' => 'rpm'],
            ],
        ];
        $recordKey = (string) Str::uuid();
        $assessment = $this->postJson($this->url('/episodes/'.$episode->getKey().'/nursing-records'), $assessmentPayload, [
            'Idempotency-Key' => $recordKey,
        ])->assertCreated()
            ->assertJsonPath('data.tipo', 'valoracion')
            ->assertJsonPath('data.valoracion.nivel_consciencia', 'alerta');
        $retry = $this->postJson($this->url('/episodes/'.$episode->getKey().'/nursing-records'), $assessmentPayload, [
            'Idempotency-Key' => $recordKey,
        ])->assertCreated();
        $this->assertSame($assessment->json('data.id'), $retry->json('data.id'));
        $this->assertSame(1, RegistroEnfermeria::query()->where('episodio_clinico_id', $episode->getKey())->count());

        $procedure = $this->postJson($this->url('/episodes/'.$episode->getKey().'/nursing-records'), [
            'tipo' => 'procedimiento',
            'nota' => 'Procedimiento sintético documentado.',
            'procedimiento' => [
                'codigo' => 'TEST-PROC',
                'nombre' => 'Procedimiento ficticio',
                'resultado' => 'Registrado para prueba.',
            ],
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()
            ->assertJsonPath('data.procedimientos.0.nombre', 'Procedimiento ficticio');

        $this->patchJson($this->url('/nursing-records/'.$assessment->json('data.id').'/note'), [
            'nota' => 'Nota corregida de prueba.',
            'justificacion' => 'Corrección de dato sintético.',
        ])->assertOk()->assertJsonPath('data.nota', 'Nota corregida de prueba.');

        $plan = $this->postJson($this->url('/episodes/'.$episode->getKey().'/care-plans'))
            ->assertCreated()->json('data');
        $item = $this->postJson($this->url('/care-plans/'.$plan['id'].'/items'), [
            'tipo' => 'intervencion',
            'objetivo' => 'Objetivo sintético de prueba.',
            'intervencion' => 'Actividad ficticia.',
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()->json('data');

        $this->postJson($this->url('/care-plans/'.$plan['id'].'/close'), [
            'estado' => 'completado',
        ])->assertStatus(409)->assertJsonPath('error', 'care_plan_pending_activities');
        $this->postJson($this->url('/care-plan-items/'.$item['id'].'/transition'), [
            'estado' => 'completado',
            'resultado' => 'Actividad ficticia completada.',
        ])->assertOk()->assertJsonPath('data.estado', 'completado');
        $this->postJson($this->url('/care-plans/'.$plan['id'].'/close'), [
            'estado' => 'completado',
        ])->assertOk()->assertJsonPath('data.estado', 'completado');

        $this->getJson($this->url('/episodes/'.$episode->getKey().'/nursing-records'))
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->assertDatabaseHas('procedimientos_enfermeria', [
            'registro_enfermeria_id' => $procedure->json('data.id'),
            'realizado_por_enfermero_id' => $this->nurse->getKey(),
        ]);
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'nursing_note_corrected',
            'entidad_id' => $assessment->json('data.id'),
        ]);
        $this->assertGreaterThanOrEqual(1, PlanCuidadosItem::query()->where('plan_cuidados_id', $plan['id'])->count());
        $this->assertDatabaseHas('auditoria_operaciones', ['accion' => 'nursing_activity_state_changed']);
        $this->assertGreaterThanOrEqual(1, AccesoHistorialLog::query()
            ->where('paciente_id', $episode->paciente_id)
            ->where('recurso_tipo', RegistroEnfermeria::class)
            ->count());
    }

    public function test_medication_administration_requires_a_signed_order_from_the_same_episode(): void
    {
        $episode = $this->createEpisode();
        $doctor = $this->createDoctor()['doctor'];
        $service = ServicioHospitalario::factory()->create(['hospital_id' => $this->site->getKey()]);
        $consultation = ConsultaMedica::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'medico_id' => $doctor->getKey(),
            'servicio_hospitalario_id' => $service->getKey(),
        ]);
        $prescription = Receta::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'consulta_medica_id' => $consultation->getKey(),
            'medico_prescriptor_id' => $doctor->getKey(),
            'estado' => 'firmada',
            'emitida_en' => now(),
            'firmada_en' => now(),
        ]);
        $presentation = PresentacionMedicamento::factory()->create();
        $item = RecetaItem::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'receta_id' => $prescription->getKey(),
            'presentacion_medicamento_id' => $presentation->getKey(),
            'unidad_dosis' => 'unidad prueba',
        ]);
        $payload = [
            'tipo' => 'medicacion',
            'nota' => 'Registro ficticio de administración.',
            'medicacion' => [
                'receta_item_id' => $item->getKey(),
                'estado' => 'administrado',
                'dosis_administrada' => 1,
                'unidad_dosis' => 'unidad prueba',
                'administrado_en' => now()->toIso8601String(),
            ],
        ];
        $idempotencyKey = (string) Str::uuid();

        $created = $this->postJson($this->url('/episodes/'.$episode->getKey().'/nursing-records'), $payload, [
            'Idempotency-Key' => $idempotencyKey,
        ])->assertCreated()
            ->assertJsonPath('data.administraciones_medicamentos.0.estado', 'administrado');
        $this->postJson($this->url('/episodes/'.$episode->getKey().'/nursing-records'), $payload, [
            'Idempotency-Key' => $idempotencyKey,
        ])->assertCreated();
        $this->assertSame(1, $item->administraciones()->count());

        $draft = Receta::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'consulta_medica_id' => $consultation->getKey(),
            'medico_prescriptor_id' => $doctor->getKey(),
            'estado' => 'borrador',
            'emitida_en' => null,
            'firmada_en' => null,
        ]);
        $draftItem = RecetaItem::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'receta_id' => $draft->getKey(),
            'presentacion_medicamento_id' => $presentation->getKey(),
        ]);
        $before = RegistroEnfermeria::query()->count();
        $this->postJson($this->url('/episodes/'.$episode->getKey().'/nursing-records'), [
            ...$payload,
            'medicacion' => [...$payload['medicacion'], 'receta_item_id' => $draftItem->getKey()],
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(409)
            ->assertJsonPath('error', 'nursing_medication_order_invalid');
        $this->assertSame($before, RegistroEnfermeria::query()->count());
        $this->assertSame($item->getKey(), $created->json('data.administraciones_medicamentos.0.receta_item_id'));
    }

    public function test_emergency_assignment_evaluation_transfer_and_terminal_transitions_are_traced(): void
    {
        $this->activateProtocol([]);
        [$episode, $emergency] = $this->createEpisodeWithEmergency();
        $triage = $this->postJson($this->url('/episodes/'.$episode->getKey().'/triage'), [
            'nivel_prioridad' => 2,
            'motivo_consulta' => 'Motivo sintético de emergencia.',
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

        $this->postJson($this->url('/emergencies/'.$emergency->getKey().'/status'), [
            'estado' => 'en_evaluacion',
            'motivo' => 'Solicitud sintética de transición.',
        ])->assertStatus(409)->assertJsonPath('error', 'emergency_evaluation_required');

        $service = ServicioHospitalario::factory()->create(['hospital_id' => $this->site->getKey()]);
        $destination = ServicioHospitalario::factory()->create(['hospital_id' => $this->site->getKey()]);
        $this->patchJson($this->url('/emergencies/'.$emergency->getKey().'/assignment'), [
            'servicio_hospitalario_id' => $service->getKey(),
            'responsable_personal_hospitalario_id' => $this->nurseStaff->getKey(),
        ])->assertOk()->assertJsonPath('data.servicio_responsable.id', $service->getKey());

        $doctor = $this->createDoctor();
        Sanctum::actingAs($doctor['user']);
        $evaluation = $this->postJson($this->url('/emergencies/'.$emergency->getKey().'/evaluations'), [
            'tipo' => 'primaria',
            'prioridad' => 'urgente',
            'hallazgos' => 'Hallazgo ficticio, sin recomendación clínica.',
        ])->assertCreated()->assertJsonPath('data.prioridad', 'urgente');
        $this->assertDatabaseHas('emergencias_evaluaciones', [
            'id' => $evaluation->json('data.id'),
            'emergencia_ingreso_id' => $emergency->getKey(),
        ]);
        $this->assertSame('en_evaluacion', $emergency->fresh()->estado->value);

        Sanctum::actingAs($this->nurseUser);
        $this->postJson($this->url('/emergencies/'.$emergency->getKey().'/transfers'), [
            'servicio_destino_id' => $destination->getKey(),
            'motivo' => 'Traslado interno ficticio.',
        ])->assertOk()->assertJsonPath('data.servicio_responsable.id', $destination->getKey());
        $this->postJson($this->url('/emergencies/'.$emergency->getKey().'/status'), [
            'estado' => 'alta',
            'motivo' => 'Cierre de emergencia de prueba.',
        ])->assertOk()->assertJsonPath('data.estado', 'alta');
        $this->postJson($this->url('/emergencies/'.$emergency->getKey().'/status'), [
            'estado' => 'triaje',
            'motivo' => 'Transición inválida de prueba.',
        ])->assertStatus(409)->assertJsonPath('error', 'emergency_state_transition_invalid');

        $this->getJson($this->url('/emergencies/'.$emergency->getKey().'/history'))
            ->assertOk()
            ->assertJsonFragment(['tipo' => 'traslado'])
            ->assertJsonFragment(['estado_nuevo' => 'alta']);
        $this->getJson($this->url('/emergencies/'.$emergency->getKey().'/evaluations'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $evaluation->json('data.id'));
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'emergency_transferred',
            'entidad_id' => $emergency->getKey(),
        ]);
        $this->assertSame(0, DB::table('ingresos_hospitalarios')
            ->where('episodio_clinico_id', $episode->getKey())->count());
        $this->assertSame(0, DB::table('hospitalizaciones')
            ->where('episodio_clinico_id', $episode->getKey())->count());
    }

    public function test_completeness_alerts_are_informational_and_reads_are_audited(): void
    {
        $this->activateProtocol(['frecuencia_cardiaca', 'temperatura']);
        [$episode, $emergency] = $this->createEpisodeWithEmergency();
        $this->postJson($this->url('/episodes/'.$episode->getKey().'/triage'), [
            'nivel_prioridad' => 1,
            'motivo_consulta' => 'Motivo sintético.',
            'signos_vitales' => [
                ['tipo' => 'frecuencia_cardiaca', 'valor' => 80, 'unidad' => 'lpm'],
            ],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

        $alerts = $this->getJson($this->url('/clinical/alerts?episodio_id='.$episode->getKey()))
            ->assertOk()
            ->assertJsonFragment([
                'codigo' => 'evaluacion_triaje_pendiente',
                'nivel' => 'informativa',
            ])
            ->assertJsonFragment([
                'codigo' => 'signos_vitales_incompletos',
                'tipos_faltantes' => ['temperatura'],
            ]);
        $this->assertStringNotContainsString('hallazgos', $alerts->getContent());
        $this->assertStringNotContainsString('paciente', $alerts->getContent());
        $this->assertStringNotContainsString('documento', $alerts->getContent());
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'clinical_alerts_viewed',
            'entidad_id' => $episode->getKey(),
        ]);
        $this->assertDatabaseHas('accesos_historial_logs', [
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => $episode->paciente_id,
            'accion' => 'lectura',
            'recurso_tipo' => EpisodioClinico::class,
        ]);
        $this->assertSame('triaje', $emergency->fresh()->estado->value);
    }

    public function test_clinical_permissions_and_site_scoping_are_enforced(): void
    {
        $episode = $this->createEpisode();
        $unprivileged = User::factory()->create();
        $this->addHospitalMembership($unprivileged, (int) $this->site->getKey());
        Sanctum::actingAs($unprivileged);

        $this->getJson($this->url('/episodes/'.$episode->getKey().'/nursing-records'))->assertForbidden();
        $this->getJson($this->url('/clinical/alerts'))->assertForbidden();
        $this->postJson($this->url('/episodes/'.$episode->getKey().'/nursing-records'), [
            'tipo' => 'observacion',
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();

        $otherSite = Sede::factory()->create();
        $otherUser = User::factory()->create();
        $this->grantPermissionsAt($otherUser, (int) $otherSite->getKey(), ['triage.read']);
        $this->grantPermissionsAt($otherUser, (int) $this->site->getKey(), ['triage.read']);
        $otherEpisode = EpisodioClinico::factory()->create(['hospital_id' => $otherSite->getKey()]);
        Sanctum::actingAs($otherUser);
        $this->getJson('/api/v1/hospitals/'.$otherSite->getKey().'/episodes/'.$episode->getKey().'/triage')
            ->assertNotFound();
        $this->getJson('/api/v1/hospitals/'.$this->site->getKey().'/episodes/'.$otherEpisode->getKey().'/triage')
            ->assertNotFound();
    }

    /**
     * @param  list<string>  $requiredSigns
     */
    private function activateProtocol(array $requiredSigns): int
    {
        $levels = [];
        for ($level = 1; $level <= 5; $level++) {
            $levels[] = [
                'nivel_prioridad' => $level,
                'codigo' => 'TEST-'.$level,
                'nombre' => 'Categoría sintética '.$level,
                'criterios' => 'Criterio ficticio de prueba para nivel '.$level.'.',
            ];
        }

        $protocol = $this->postJson($this->url('/triage/protocols'), [
            'codigo' => 'TEST-TRIAGE',
            'version' => '1.0',
            'nombre' => 'Protocolo ficticio de prueba',
            'descripcion' => 'Configuración sintética; no representa protocolo clínico.',
            'signos_requeridos' => $requiredSigns,
            'niveles' => $levels,
        ])->assertCreated()->json('data');
        $this->postJson($this->url('/triage/protocols/'.$protocol['id'].'/activate'))
            ->assertOk()
            ->assertJsonPath('data.estado', 'activo');

        return (int) $protocol['id'];
    }

    private function createEpisode(): EpisodioClinico
    {
        $episode = EpisodioClinico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'estado' => 'abierto',
        ]);

        return $episode;
    }

    /**
     * @return array{EpisodioClinico, EmergenciaIngreso}
     */
    private function createEpisodeWithEmergency(bool $temporary = false): array
    {
        $patient = Paciente::factory()->create([
            'estado_identidad' => $temporary ? 'temporal' : 'no_verificada',
        ]);
        $episode = EpisodioClinico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => $patient->getKey(),
            'tipo' => 'emergencia',
            'estado' => 'abierto',
        ]);
        $emergency = EmergenciaIngreso::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'registrado_por_user_id' => $this->nurseUser->getKey(),
            'estado' => 'registrado',
        ]);

        return [$episode, $emergency];
    }

    /**
     * @return array{user: User, staff: PersonalHospitalario, doctor: Medico}
     */
    private function createDoctor(): array
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, ['emergencies.read', 'emergencies.manage', 'clinical.read']);
        $staff = PersonalHospitalario::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'user_id' => $user->getKey(),
        ]);
        $doctor = Medico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'personal_hospitalario_id' => $staff->getKey(),
        ]);

        return ['user' => $user, 'staff' => $staff, 'doctor' => $doctor];
    }

    private function url(string $path): string
    {
        return '/api/v1/hospitals/'.$this->site->getKey().'/'.ltrim($path, '/');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function grantPermissions(User $user, array $permissions): void
    {
        $this->grantPermissionsAt($user, (int) $this->site->getKey(), $permissions);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function grantPermissionsAt(User $user, int $hospitalId, array $permissions): void
    {
        $this->addHospitalMembership($user, $hospitalId);
        foreach ($permissions as $permission) {
            $permissionId = DB::table('permissions')
                ->where('name', $permission)
                ->where('guard_name', 'web')
                ->value('id');
            if ($permissionId === null) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $permission,
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('model_has_permissions')->insert([
                'permission_id' => $permissionId,
                'hospital_id' => $hospitalId,
                'model_type' => $user->getMorphClass(),
                'model_id' => $user->getKey(),
            ]);
        }
    }

    private function addHospitalMembership(User $user, int $hospitalId): void
    {
        if (DB::table('usuario_sedes')->where('user_id', $user->getKey())
            ->where('hospital_id', $hospitalId)->exists()) {
            return;
        }

        $hasPrimaryMembership = DB::table('usuario_sedes')
            ->where('user_id', $user->getKey())
            ->where('es_principal', true)
            ->exists();
        DB::table('usuario_sedes')->insert([
            'user_id' => $user->getKey(),
            'hospital_id' => $hospitalId,
            'es_principal' => ! $hasPrimaryMembership,
            'estado' => 'activo',
            'asignado_en' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
