<?php

namespace Tests\Feature;

use App\Domain\Administration\Models\HorarioAtencion;
use App\Domain\Administration\Models\Sede;
use App\Domain\Admissions\Models\Cita;
use App\Domain\Admissions\Models\ColaAtencion;
use App\Domain\Admissions\Models\ConfiguracionTurno;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Admissions\Models\Ficha;
use App\Domain\Admissions\Models\Turno;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Domain\Clinical\Models\Triaje;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\PatientRegistry\Models\PacienteIdentificacionTemporal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdmissionsWorkflowApiTest extends TestCase
{
    use DatabaseTransactions;

    private Sede $site;

    private User $user;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Admissions workflow integration tests require PostgreSQL.');
        }

        $this->site = Sede::factory()->create();
        $this->user = User::factory()->create();
        $this->grantPermissions($this->user, [
            'appointments.manage',
            'admissions.manage',
            'turns.manage',
            'turns.priority.manage',
            'turns.display',
        ]);
        $this->date = CarbonImmutable::now($this->site->zona_horaria)->addDay()->toDateString();
        Sanctum::actingAs($this->user);
    }

    public function test_admission_accepts_registered_and_temporary_patients_and_is_idempotent(): void
    {
        [$queue] = $this->createQueue();
        $patient = Paciente::factory()->create([
            'nombres' => 'Persona Registrada',
            'apellidos' => 'Ficticia',
        ]);
        $key = (string) Str::uuid();
        $payload = [
            'paciente_id' => $patient->getKey(),
            'cola_atencion_id' => $queue->getKey(),
            'tipo' => 'ambulatorio',
            'motivo_ingreso' => 'Consulta de prueba',
        ];

        $first = $this->postJson($this->url('/admissions'), $payload, ['Idempotency-Key' => $key])
            ->assertCreated()
            ->assertJsonPath('data.tipo', 'ambulatorio');
        $second = $this->postJson($this->url('/admissions'), $payload, ['Idempotency-Key' => $key])
            ->assertCreated();

        $this->assertSame($first->json('data.episodio_id'), $second->json('data.episodio_id'));
        $this->assertSame($first->json('data.ficha.numero'), $second->json('data.ficha.numero'));
        $this->assertSame(1, EpisodioClinico::query()->where('paciente_id', $patient->getKey())->count());
        $this->assertSame(1, Ficha::query()->where('episodio_clinico_id', $first->json('data.episodio_id'))->count());

        $temporary = PacienteIdentificacionTemporal::factory()->create([
            'hospital_id' => $this->site->getKey(),
        ]);
        $emergencyAdmission = $this->postJson($this->url('/admissions'), [
            'codigo_temporal' => $temporary->codigo_temporal,
            'cola_atencion_id' => $queue->getKey(),
            'tipo' => 'emergencia',
            'motivo_ingreso' => 'Identidad temporal de prueba',
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()
            ->assertJsonPath('data.tipo', 'emergencia')
            ->assertJsonPath('data.paciente.id', $temporary->paciente_id);
        $emergencyEpisodeId = $emergencyAdmission->json('data.episodio_id');
        $this->assertNotNull($emergencyAdmission->json('data.emergencia_ingreso_id'));
        $this->assertSame(1, EmergenciaIngreso::query()->where('episodio_clinico_id', $emergencyEpisodeId)->count());
        $this->assertSame(0, Triaje::query()->where('episodio_clinico_id', $emergencyEpisodeId)->count());
        $this->assertDatabaseHas('emergencias_eventos', [
            'hospital_id' => $this->site->getKey(),
            'emergencia_ingreso_id' => $emergencyAdmission->json('data.emergencia_ingreso_id'),
            'tipo' => 'ingreso_registrado',
            'estado_nuevo' => 'registrado',
        ]);
        $this->assertDatabaseHas('pacientes_identificaciones_temporales', [
            'id' => $temporary->getKey(),
            'emergencia_ingreso_id' => $emergencyAdmission->json('data.emergencia_ingreso_id'),
        ]);
    }

    public function test_admission_rejects_reuse_of_idempotency_key_for_different_request_and_serializes_ticket_numbers(): void
    {
        [$queue] = $this->createQueue();
        $firstPatient = Paciente::factory()->create();
        $key = (string) Str::uuid();
        $payload = [
            'paciente_id' => $firstPatient->getKey(),
            'cola_atencion_id' => $queue->getKey(),
            'tipo' => 'ambulatorio',
            'motivo_ingreso' => 'Motivo ficticio',
        ];
        $first = $this->postJson($this->url('/admissions'), $payload, ['Idempotency-Key' => $key])
            ->assertCreated();

        config(['database.connections.admission_lock_probe' => config('database.connections.'.DB::getDefaultConnection())]);
        DB::purge('admission_lock_probe');
        $admissionLock = DB::connection('admission_lock_probe')->selectOne(
            'SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0)) AS acquired',
            ['admission:numbering:'.$this->site->getKey()],
        );
        $this->assertContains($admissionLock->acquired, [false, 'f', '0', 0]);

        $this->postJson($this->url('/admissions'), [
            ...$payload,
            'paciente_id' => Paciente::factory()->create()->getKey(),
        ], ['Idempotency-Key' => $key])
            ->assertStatus(409)
            ->assertJsonPath('error', 'idempotency_key_reused');

        $second = $this->postJson($this->url('/admissions'), [
            ...$payload,
            'paciente_id' => Paciente::factory()->create()->getKey(),
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

        $this->assertNotSame($first->json('data.ficha.numero'), $second->json('data.ficha.numero'));
        $this->assertNotSame(
            $first->json('data.ficha.turnos.0.numero'),
            $second->json('data.ficha.turnos.0.numero'),
        );
        $this->assertSame(2, Ficha::query()->where('hospital_id', $this->site->getKey())->count());
        $this->assertSame(2, Turno::query()->where('hospital_id', $this->site->getKey())->count());
    }

    public function test_appointment_availability_conflicts_rescheduling_cancellation_and_audit(): void
    {
        $schedule = $this->createSchedule();
        $patient = Paciente::factory()->create();

        $availability = $this->getJson($this->url('/appointments/availability?'.http_build_query([
            'fecha' => $this->date,
            'medico_id' => $schedule->medico_id,
        ])))->assertOk();
        $this->assertNotEmpty($availability->json('data'));

        $appointment = $this->postJson($this->url('/appointments'), [
            'paciente_id' => $patient->getKey(),
            'horario_atencion_id' => $schedule->getKey(),
            'fecha' => $this->date,
            'hora_inicio' => '09:00',
            'motivo' => 'Consulta ficticia',
        ])->assertCreated()->json('data');

        $this->postJson($this->url('/appointments'), [
            'paciente_id' => Paciente::factory()->create()->getKey(),
            'horario_atencion_id' => $schedule->getKey(),
            'fecha' => $this->date,
            'hora_inicio' => '09:00',
        ])->assertStatus(409)->assertJsonPath('error', 'appointment_time_conflict');
        $this->assertSame(1, Cita::query()->where('hospital_id', $this->site->getKey())->count());

        config(['database.connections.appointment_lock_probe' => config('database.connections.'.DB::getDefaultConnection())]);
        DB::purge('appointment_lock_probe');
        $lock = DB::connection('appointment_lock_probe')->selectOne(
            'SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0)) AS acquired',
            ['appointment:doctor:'.$this->site->getKey().':'.$schedule->medico_id],
        );
        $this->assertContains($lock->acquired, [false, 'f', '0', 0]);

        $rescheduled = $this->postJson($this->url('/appointments/'.$appointment['id'].'/reschedule'), [
            'horario_atencion_id' => $schedule->getKey(),
            'fecha' => $this->date,
            'hora_inicio' => '09:30',
        ])->assertOk();
        $this->assertTrue(CarbonImmutable::parse($rescheduled->json('data.inicia_en'))
            ->equalTo(CarbonImmutable::parse($this->date.' 09:30', $this->site->zona_horaria)->utc()));

        $otherSchedule = HorarioAtencion::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'dia_semana' => CarbonImmutable::createFromFormat('!Y-m-d', $this->date, $this->site->zona_horaria)->dayOfWeek,
            'hora_inicio' => '08:00:00',
            'hora_fin' => '11:00:00',
            'duracion_turno_minutos' => 30,
            'capacidad' => 1,
            'vigente_desde' => $this->date,
            'vigente_hasta' => null,
        ]);
        $this->postJson($this->url('/appointments'), [
            'paciente_id' => $patient->getKey(),
            'horario_atencion_id' => $otherSchedule->getKey(),
            'fecha' => $this->date,
            'hora_inicio' => '09:30',
        ])->assertStatus(409)->assertJsonPath('error', 'appointment_time_conflict');

        $this->postJson($this->url('/appointments/'.$appointment['id'].'/cancel'), [
            'motivo_cancelacion' => 'Cambio de disponibilidad',
        ])->assertOk()
            ->assertJsonPath('data.estado', 'cancelada')
            ->assertJsonPath('data.motivo_cancelacion', 'Cambio de disponibilidad');

        $actions = AuditoriaOperacion::query()
            ->where('entidad_tipo', Cita::class)
            ->where('entidad_id', $appointment['id'])
            ->pluck('accion')
            ->all();
        $this->assertContains('appointment_created', $actions);
        $this->assertContains('appointment_rescheduled', $actions);
        $this->assertContains('appointment_cancelled', $actions);
    }

    public function test_appointment_arrival_attendance_and_no_show_transitions(): void
    {
        $schedule = $this->createSchedule();
        [$queue] = $this->createQueue((int) $schedule->servicio_hospitalario_id);
        $patient = Paciente::factory()->create();
        $appointment = $this->postJson($this->url('/appointments'), [
            'paciente_id' => $patient->getKey(),
            'horario_atencion_id' => $schedule->getKey(),
            'fecha' => $this->date,
            'hora_inicio' => '09:00',
        ])->assertCreated()->json('data');

        $arrival = $this->postJson($this->url('/appointments/'.$appointment['id'].'/arrival'), [
            'cola_atencion_id' => $queue->getKey(),
            'tipo' => 'ambulatorio',
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()
            ->assertJsonPath('data.ficha.turnos.0.numero', 1);
        $this->assertSame($patient->getKey(), $arrival->json('data.paciente.id'));
        $this->postJson($this->url('/appointments/'.$appointment['id'].'/attendance'))
            ->assertOk()
            ->assertJsonPath('data.estado', 'completada');

        $noShowAppointment = $this->postJson($this->url('/appointments'), [
            'paciente_id' => Paciente::factory()->create()->getKey(),
            'horario_atencion_id' => $schedule->getKey(),
            'fecha' => $this->date,
            'hora_inicio' => '09:30',
        ])->assertCreated()->json('data');
        $this->postJson($this->url('/appointments/'.$noShowAppointment['id'].'/no-show'))
            ->assertOk()
            ->assertJsonPath('data.estado', 'ausente');
        $this->postJson($this->url('/appointments/'.$noShowAppointment['id'].'/no-show'))
            ->assertStatus(409)
            ->assertJsonPath('error', 'appointment_state_conflict');
    }

    public function test_turns_enforce_transitions_and_waiting_screen_never_exposes_patient_data(): void
    {
        $schedule = $this->createSchedule();
        [$queue, $config] = $this->createQueue((int) $schedule->servicio_hospitalario_id);
        $config->forceFill(['prefijo' => 'Q'])->save();
        $consultorioId = $schedule->asignacionConsultorio?->consultorio_id;
        if ($consultorioId !== null) {
            DB::table('consultorios')
                ->where('id', $consultorioId)
                ->update(['servicio_hospitalario_id' => $schedule->servicio_hospitalario_id]);
        }
        $patient = Paciente::factory()->create([
            'nombres' => 'NOMBRE-PRIVADO-TEST',
            'apellidos' => 'APELLIDO-PRIVADO-TEST',
        ]);
        $admission = $this->postJson($this->url('/admissions'), [
            'paciente_id' => $patient->getKey(),
            'cola_atencion_id' => $queue->getKey(),
            'tipo' => 'ambulatorio',
            'motivo_ingreso' => 'Motivo no público',
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $turnId = $admission->json('data.ficha.turnos.0.id');
        $this->assertNotNull($config->getKey());

        $this->postJson($this->url('/turns/'.$turnId.'/start'))
            ->assertStatus(409)
            ->assertJsonPath('error', 'turn_state_transition_invalid');
        $this->patchJson($this->url('/turns/'.$turnId.'/priority'), ['prioridad' => 4])
            ->assertOk()
            ->assertJsonPath('data.prioridad', 4);
        $this->postJson($this->url('/turns/'.$turnId.'/call'), ['consultorio_id' => $consultorioId])
            ->assertOk()
            ->assertJsonPath('data.estado', 'called')
            ->assertJsonPath('data.llamados.0.consultorio', $schedule->asignacionConsultorio->consultorio->nombre);

        $screen = $this->getJson($this->url('/waiting-screen'))->assertOk();
        $screen->assertJsonPath('data.0.numero_ficha', $admission->json('data.ficha.numero'));
        $this->assertStringNotContainsString('NOMBRE-PRIVADO-TEST', $screen->getContent());
        $this->assertStringNotContainsString('APELLIDO-PRIVADO-TEST', $screen->getContent());
        $this->assertStringNotContainsString('Motivo no público', $screen->getContent());
        $this->assertArrayNotHasKey('paciente', $screen->json('data.0'));

        $this->postJson($this->url('/turns/'.$turnId.'/start'))->assertOk()->assertJsonPath('data.estado', 'in_service');
        $this->postJson($this->url('/turns/'.$turnId.'/complete'))->assertOk()->assertJsonPath('data.estado', 'completed');
        $this->postJson($this->url('/turns/'.$turnId.'/complete'))
            ->assertStatus(409)
            ->assertJsonPath('error', 'turn_state_transition_invalid');
        $this->assertSame('completada', Ficha::query()->findOrFail($admission->json('data.ficha.id'))->estado->value);
        $this->assertGreaterThanOrEqual(1, Turno::query()->whereKey($turnId)->firstOrFail()->finalizado_en?->timestamp ?? 0);
        $this->assertSame(2, AuditoriaOperacion::query()
            ->where('entidad_tipo', Turno::class)
            ->where('entidad_id', $turnId)
            ->where('accion', 'turn_state_changed')
            ->count());
    }

    public function test_admissions_appointments_and_turns_require_permissions_for_the_requested_site(): void
    {
        $unauthorized = User::factory()->create();
        $this->addHospitalMembership($unauthorized, (int) $this->site->getKey());
        Sanctum::actingAs($unauthorized);

        $this->getJson($this->url('/appointments'))->assertForbidden();
        $this->postJson($this->url('/admissions'), [])->assertForbidden();
        $this->getJson($this->url('/waiting-screen'))->assertForbidden();

        Sanctum::actingAs($this->user);
        $otherSite = Sede::factory()->create();
        $this->getJson('/api/v1/hospitals/'.$otherSite->getKey().'/appointments')->assertForbidden();
    }

    private function createSchedule(): HorarioAtencion
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $this->date, $this->site->zona_horaria);

        return HorarioAtencion::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'dia_semana' => $day->dayOfWeek,
            'hora_inicio' => '08:00:00',
            'hora_fin' => '11:00:00',
            'duracion_turno_minutos' => 30,
            'capacidad' => 1,
            'vigente_desde' => $this->date,
            'vigente_hasta' => null,
        ]);
    }

    /**
     * @return array{ColaAtencion, ConfiguracionTurno}
     */
    private function createQueue(?int $serviceId = null): array
    {
        $attributes = [
            'hospital_id' => $this->site->getKey(),
        ];
        if ($serviceId !== null) {
            $attributes['servicio_hospitalario_id'] = $serviceId;
        }

        $queue = ColaAtencion::factory()->create($attributes);
        $configuration = ConfiguracionTurno::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'cola_atencion_id' => $queue->getKey(),
            'prefijo' => 'T',
        ]);

        return [$queue, $configuration];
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
