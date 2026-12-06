<?php

namespace Tests\Feature;

use App\Domain\Administration\Models\Cama;
use App\Domain\Administration\Models\Departamento;
use App\Domain\Administration\Models\Habitacion;
use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Administration\Models\Sede;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Clinical\Models\EvolucionMedica;
use App\Domain\Emergency\Models\AltaHospitalaria;
use App\Domain\Emergency\Models\AsignacionCama;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\Emergency\Models\Hospitalizacion;
use App\Domain\Emergency\Models\IngresoHospitalario;
use App\Domain\Emergency\Models\TrasladoHospitalario;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\PatientRegistry\Models\PacienteIdentificacionTemporal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InpatientWorkflowApiTest extends TestCase
{
    use DatabaseTransactions;

    private Sede $site;

    private User $user;

    private ServicioHospitalario $service;

    private Medico $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Inpatient workflow integration tests require PostgreSQL.');
        }

        $this->site = Sede::factory()->create();
        $this->user = User::factory()->create();
        $this->grantPermissions($this->user, ['inpatient.manage', 'clinical.read']);
        $department = Departamento::factory()->create(['hospital_id' => $this->site->getKey()]);
        $this->service = ServicioHospitalario::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'departamento_id' => $department->getKey(),
        ]);
        $personnel = PersonalHospitalario::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'user_id' => $this->user->getKey(),
            'departamento_id' => $department->getKey(),
        ]);
        $this->doctor = Medico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'personal_hospitalario_id' => $personnel->getKey(),
        ]);

        Sanctum::actingAs($this->user);
    }

    public function test_admission_requests_are_idempotently_blocked_while_pending_and_can_be_rejected(): void
    {
        $episode = $this->episode();
        $request = $this->requestAdmission($episode)->assertCreated()->json('data');

        $this->postJson($this->url('/episodes/'.$episode->getKey().'/inpatient-requests'), $this->admissionPayload())
            ->assertStatus(409)
            ->assertJsonPath('error', 'inpatient_request_already_pending');

        $this->postJson($this->url('/inpatient-requests/'.$request['id'].'/decision'), [
            'decision' => 'rechazado',
            'motivo_decision' => 'No requiere internación según evaluación del equipo.',
        ])->assertOk()->assertJsonPath('data.estado', 'rechazado');

        $this->assertSame(1, IngresoHospitalario::query()
            ->where('episodio_clinico_id', $episode->getKey())
            ->where('estado', 'rechazado')
            ->count());
        $this->assertDatabaseHas('auditoria_operaciones', [
            'hospital_id' => $this->site->getKey(),
            'accion' => 'inpatient_admission_decided',
            'entidad_tipo' => IngresoHospitalario::class,
            'entidad_id' => $request['id'],
        ]);
    }

    public function test_temporary_identity_can_be_hospitalized_without_creating_a_second_patient(): void
    {
        $temporary = PacienteIdentificacionTemporal::factory()->create([
            'hospital_id' => $this->site->getKey(),
        ]);
        $episode = EpisodioClinico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => $temporary->paciente_id,
        ]);
        $request = $this->requestAdmission($episode)->assertCreated()->json('data');
        $this->postJson($this->url('/inpatient-requests/'.$request['id'].'/decision'), [
            'decision' => 'aceptado',
        ])->assertOk();
        $stay = Hospitalizacion::query()->where('ingreso_hospitalario_id', $request['id'])->firstOrFail();

        $this->getJson($this->url('/hospitalizations/'.$stay->getKey()))
            ->assertOk()
            ->assertJsonPath('data.paciente.id', $temporary->paciente_id)
            ->assertJsonPath('data.episodio_clinico_id', $episode->getKey());
        $this->assertSame(1, Paciente::query()->whereKey($temporary->paciente_id)->count());
        $this->assertDatabaseHas('pacientes_identificaciones_temporales', [
            'id' => $temporary->getKey(),
            'paciente_id' => $temporary->paciente_id,
            'hospital_id' => $this->site->getKey(),
        ]);
    }

    public function test_admission_bed_transfer_and_discharge_preserve_history_and_audit(): void
    {
        $episode = $this->episode();
        $consultation = ConsultaMedica::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'medico_id' => $this->doctor->getKey(),
            'servicio_hospitalario_id' => $this->service->getKey(),
        ]);
        $note = new EvolucionMedica;
        $note->forceFill([
            'hospital_id' => $this->site->getKey(),
            'consulta_medica_id' => $consultation->getKey(),
            'autor_user_id' => $this->user->getKey(),
            'contenido' => 'Nota ficticia conservada durante la internación.',
            'soap_subjetivo' => 'Relato ficticio de prueba.',
            'soap_objetivo' => 'Hallazgo sintético de prueba.',
            'soap_evaluacion' => 'Evaluación documentada para prueba.',
            'soap_plan' => 'Plan sintético de continuidad.',
            'estado' => 'borrador',
            'registrada_en' => now(),
        ])->save();
        $room = $this->room();
        $origin = $this->bed($room);
        $destination = $this->bed($room);
        $request = $this->requestAdmission($episode)->assertCreated()->json('data');
        $this->postJson($this->url('/inpatient-requests/'.$request['id'].'/decision'), [
            'decision' => 'aceptado',
        ])->assertOk()->assertJsonPath('data.estado', 'aceptado');

        $stay = Hospitalizacion::query()->where('ingreso_hospitalario_id', $request['id'])->firstOrFail();
        $this->getJson($this->url('/bed-availability'))->assertOk()->assertJsonCount(2, 'data');
        $assignment = $this->postJson($this->url('/hospitalizations/'.$stay->getKey().'/bed-assignments'), [
            'cama_id' => $origin->getKey(),
        ])->assertCreated()->json('data');

        $this->postJson($this->url('/hospitalizations/'.$stay->getKey().'/bed-assignments'), [
            'cama_id' => $destination->getKey(),
        ])->assertStatus(409)->assertJsonPath('error', 'inpatient_bed_already_assigned');
        $this->assertSame(1, AsignacionCama::query()
            ->where('hospitalizacion_id', $stay->getKey())
            ->whereNull('liberada_en')
            ->count());

        $transfer = $this->postJson($this->url('/hospitalizations/'.$stay->getKey().'/transfers'), [
            'cama_destino_id' => $destination->getKey(),
            'motivo' => 'Reubicación interna solicitada por el servicio.',
        ])->assertCreated()->json('data');
        $this->assertDatabaseHas('camas', ['id' => $destination->getKey(), 'estado' => 'reservada']);
        $this->getJson($this->url('/bed-availability'))->assertOk()->assertJsonCount(0, 'data');

        $this->postJson($this->url('/inpatient-transfers/'.$transfer['id'].'/accept'))
            ->assertOk()->assertJsonPath('data.estado', 'aceptado');
        $this->postJson($this->url('/inpatient-transfers/'.$transfer['id'].'/complete'))
            ->assertOk()->assertJsonPath('data.estado', 'completado');

        $this->assertDatabaseHas('asignaciones_camas', [
            'id' => $assignment['id'],
            'liberada_por_user_id' => $this->user->getKey(),
        ]);
        $this->assertSame(1, AsignacionCama::query()
            ->where('hospitalizacion_id', $stay->getKey())
            ->whereNull('liberada_en')
            ->count());
        $this->assertDatabaseHas('camas', ['id' => $origin->getKey(), 'estado' => 'disponible']);
        $this->assertDatabaseHas('camas', ['id' => $destination->getKey(), 'estado' => 'disponible']);

        $this->postJson($this->url('/hospitalizations/'.$stay->getKey().'/discharge'), [
            'destino' => 'domicilio',
            'instrucciones' => 'Indicaciones de continuidad registradas por el profesional responsable.',
        ])->assertCreated()
            ->assertJsonPath('data.hospitalizacion_id', $stay->getKey());

        $stay->refresh();
        $episode->refresh();
        $this->assertSame('alta', $stay->estado->value);
        $this->assertSame('completado', $episode->estado->value);
        $this->assertSame($episode->getKey(), $stay->episodio_clinico_id);
        $this->assertSame(1, AltaHospitalaria::query()->where('hospitalizacion_id', $stay->getKey())->count());
        $this->assertSame(0, AsignacionCama::query()
            ->where('hospitalizacion_id', $stay->getKey())
            ->whereNull('liberada_en')
            ->count());
        $this->assertDatabaseHas('auditoria_operaciones', [
            'hospital_id' => $this->site->getKey(),
            'accion' => 'inpatient_discharged',
            'entidad_tipo' => AltaHospitalaria::class,
        ]);
        $this->assertDatabaseHas('auditoria_operaciones', [
            'hospital_id' => $this->site->getKey(),
            'accion' => 'inpatient_transfer_completed',
            'entidad_tipo' => TrasladoHospitalario::class,
            'entidad_id' => $transfer['id'],
        ]);

        $this->getJson($this->url('/hospitalizations/'.$stay->getKey().'/history'))
            ->assertOk()
            ->assertJsonPath('data.episodio_clinico_id', $episode->getKey())
            ->assertJsonPath('data.estado', 'alta')
            ->assertJsonPath('data.historia_clinica_relacionada.consultas.0.notas_medicas.0.id', $note->getKey())
            ->assertJsonPath(
                'data.historia_clinica_relacionada.consultas.0.notas_medicas.0.soap.subjetivo',
                'Relato ficticio de prueba.',
            );
        $this->getJson($this->url('/hospitalizations'))
            ->assertOk()
            ->assertJsonMissingPath('data.0.historia_clinica_relacionada');
    }

    public function test_unavailable_transfer_destination_rolls_back_without_releasing_origin(): void
    {
        $room = $this->room();
        $origin = $this->bed($room);
        $occupied = $this->bed($room);
        $firstStay = $this->admitAndAssign($this->episode(), $origin);
        $this->admitAndAssign($this->episode(), $occupied);

        $this->postJson($this->url('/hospitalizations/'.$firstStay->getKey().'/transfers'), [
            'cama_destino_id' => $occupied->getKey(),
            'motivo' => 'Solicitud sintética de traslado.',
        ])->assertStatus(409)->assertJsonPath('error', 'bed_unavailable');

        $this->assertSame(0, TrasladoHospitalario::query()
            ->where('hospitalizacion_id', $firstStay->getKey())
            ->count());
        $this->assertSame(1, AsignacionCama::query()
            ->where('hospitalizacion_id', $firstStay->getKey())
            ->whereNull('liberada_en')
            ->where('cama_id', $origin->getKey())
            ->count());
    }

    public function test_room_and_bed_management_validates_location_and_operational_status(): void
    {
        $department = Departamento::query()->findOrFail($this->service->departamento_id);
        $room = $this->postJson($this->url('/rooms'), [
            'departamento_id' => $department->getKey(),
            'servicio_hospitalario_id' => $this->service->getKey(),
            'edificio' => 'Edificio de prueba',
            'piso' => '2',
            'codigo' => 'HAB-TEST-1',
            'nombre' => 'Habitación ficticia',
            'tipo' => 'general',
        ])->assertCreated()->json('data');

        $bed = $this->postJson($this->url('/rooms/'.$room['id'].'/beds'), [
            'codigo' => 'CAM-TEST-1',
        ])->assertCreated()->json('data');
        $this->assertSame('disponible', $bed['estado']);

        $this->patchJson($this->url('/beds/'.$bed['id'].'/status'), [
            'estado' => 'mantenimiento',
        ])->assertOk()->assertJsonPath('data.disponible', false);
        $this->getJson($this->url('/bed-availability'))->assertOk()->assertJsonCount(0, 'data');

        $this->patchJson($this->url('/beds/'.$bed['id'].'/status'), [
            'estado' => 'desconocido',
        ])->assertStatus(422);
        $this->assertDatabaseHas('auditoria_operaciones', [
            'hospital_id' => $this->site->getKey(),
            'accion' => 'inpatient_room_created',
            'entidad_tipo' => Habitacion::class,
            'entidad_id' => $room['id'],
        ]);
    }

    public function test_pending_transfer_blocks_discharge_and_cancellation_releases_destination(): void
    {
        $room = $this->room();
        $origin = $this->bed($room);
        $destination = $this->bed($room);
        $stay = $this->admitAndAssign($this->episode(), $origin);

        $transfer = $this->postJson($this->url('/hospitalizations/'.$stay->getKey().'/transfers'), [
            'cama_destino_id' => $destination->getKey(),
            'motivo' => 'Traslado de prueba pendiente.',
        ])->assertCreated()->json('data');

        $this->postJson($this->url('/hospitalizations/'.$stay->getKey().'/discharge'), [
            'destino' => 'domicilio',
            'instrucciones' => 'Indicaciones de alta ficticias.',
        ])->assertStatus(409)->assertJsonPath('error', 'inpatient_transfer_pending');
        $this->assertSame('admitida', $stay->fresh()->estado->value);

        $this->postJson($this->url('/inpatient-transfers/'.$transfer['id'].'/cancel'), [
            'motivo' => 'Se cancela la solicitud de traslado.',
        ])->assertOk()->assertJsonPath('data.estado', 'cancelado');
        $this->assertDatabaseHas('camas', ['id' => $destination->getKey(), 'estado' => 'disponible']);
        $this->assertSame(1, AsignacionCama::query()
            ->where('hospitalizacion_id', $stay->getKey())
            ->whereNull('liberada_en')
            ->where('cama_id', $origin->getKey())
            ->count());
    }

    public function test_postgres_has_partial_unique_indexes_for_concurrent_bed_and_transfer_operations(): void
    {
        $indexes = collect(DB::select(
            <<<'SQL'
                SELECT indexname
                FROM pg_indexes
                WHERE schemaname = current_schema()
                  AND indexname IN (
                    'asignaciones_camas_cama_activa_unique',
                    'asignaciones_camas_estancia_activa_unique',
                    'ingresos_hospitalarios_pending_episode_unique',
                    'traslados_hospitalarios_pending_destination_unique',
                    'traslados_hospitalarios_pending_stay_unique'
                  )
            SQL,
        ))->pluck('indexname')->all();

        $this->assertCount(5, $indexes);

        $bedConstraints = collect(DB::select(
            <<<'SQL'
                SELECT conname
                FROM pg_constraint
                WHERE conrelid = 'camas'::regclass
                  AND contype = 'c'
            SQL,
        ))->pluck('conname')->all();

        $this->assertContains('camas_estado_inpatient_check', $bedConstraints);
        $this->assertNotContains('camas_estado_check', $bedConstraints);
    }

    public function test_inpatient_routes_require_permission_and_membership_at_the_requested_site(): void
    {
        $unauthorized = User::factory()->create();
        $this->addHospitalMembership($unauthorized, (int) $this->site->getKey());
        Sanctum::actingAs($unauthorized);

        $this->getJson($this->url('/hospitalizations'))->assertForbidden();
        $this->postJson($this->url('/rooms'), [])->assertForbidden();

        Sanctum::actingAs($this->user);
        $otherSite = Sede::factory()->create();
        $this->getJson('/api/v1/hospitals/'.$otherSite->getKey().'/hospitalizations')->assertForbidden();
    }

    public function test_clinical_history_requires_the_separate_clinical_read_permission(): void
    {
        $episode = $this->episode();
        $request = $this->requestAdmission($episode)->assertCreated()->json('data');
        $this->postJson($this->url('/inpatient-requests/'.$request['id'].'/decision'), [
            'decision' => 'aceptado',
        ])->assertOk();
        $stay = Hospitalizacion::query()->where('ingreso_hospitalario_id', $request['id'])->firstOrFail();

        $limited = User::factory()->create();
        $this->grantPermissions($limited, ['inpatient.manage']);
        Sanctum::actingAs($limited);

        $this->getJson($this->url('/hospitalizations/'.$stay->getKey()))->assertOk();
        $this->getJson($this->url('/hospitalizations/'.$stay->getKey().'/history'))->assertForbidden();
    }

    public function test_emergency_episode_transitions_to_admitted_and_discharged_with_inpatient_workflow(): void
    {
        $episode = $this->episode();
        $emergency = EmergenciaIngreso::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
            'estado' => 'en_evaluacion',
        ]);
        $request = $this->requestAdmission($episode)->assertCreated()->json('data');
        $this->postJson($this->url('/inpatient-requests/'.$request['id'].'/decision'), [
            'decision' => 'aceptado',
        ])->assertOk();

        $this->assertDatabaseHas('emergencias_ingresos', [
            'id' => $emergency->getKey(),
            'estado' => 'admitido',
        ]);

        $stay = Hospitalizacion::query()->where('ingreso_hospitalario_id', $request['id'])->firstOrFail();
        $this->postJson($this->url('/hospitalizations/'.$stay->getKey().'/discharge'), [
            'destino' => 'domicilio',
            'instrucciones' => 'Seguimiento documentado por el profesional autorizado.',
        ])->assertCreated();

        $this->assertDatabaseHas('emergencias_ingresos', [
            'id' => $emergency->getKey(),
            'estado' => 'alta',
        ]);
    }

    private function episode(): EpisodioClinico
    {
        return EpisodioClinico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => Paciente::factory()->create()->getKey(),
        ]);
    }

    private function room(): Habitacion
    {
        $department = Departamento::factory()->create(['hospital_id' => $this->site->getKey()]);

        return Habitacion::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'departamento_id' => $department->getKey(),
            'servicio_hospitalario_id' => $this->service->getKey(),
        ]);
    }

    private function bed(Habitacion $room): Cama
    {
        return Cama::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'habitacion_id' => $room->getKey(),
        ]);
    }

    private function admissionPayload(): array
    {
        return [
            'servicio_solicitado_id' => $this->service->getKey(),
            'motivo' => 'Observación hospitalaria requerida.',
            'indicacion' => 'Ingresar a la unidad para observación profesional.',
        ];
    }

    private function requestAdmission(EpisodioClinico $episode)
    {
        return $this->postJson(
            $this->url('/episodes/'.$episode->getKey().'/inpatient-requests'),
            $this->admissionPayload(),
        );
    }

    private function admitAndAssign(EpisodioClinico $episode, Cama $bed): Hospitalizacion
    {
        $request = $this->requestAdmission($episode)->assertCreated()->json('data');
        $this->postJson($this->url('/inpatient-requests/'.$request['id'].'/decision'), [
            'decision' => 'aceptado',
        ])->assertOk();
        $stay = Hospitalizacion::query()->where('ingreso_hospitalario_id', $request['id'])->firstOrFail();
        $this->postJson($this->url('/hospitalizations/'.$stay->getKey().'/bed-assignments'), [
            'cama_id' => $bed->getKey(),
        ])->assertCreated();

        return $stay;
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
        $this->addHospitalMembership($user, (int) $this->site->getKey());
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
                'hospital_id' => $this->site->getKey(),
                'model_type' => $user->getMorphClass(),
                'model_id' => $user->getKey(),
            ]);
        }
    }

    private function addHospitalMembership(User $user, int $hospitalId): void
    {
        DB::table('usuario_sedes')->insert([
            'user_id' => $user->getKey(),
            'hospital_id' => $hospitalId,
            'es_principal' => true,
            'estado' => 'activo',
            'asignado_en' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
