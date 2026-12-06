<?php

namespace Tests\Feature;

use App\Domain\Administration\Models\Sede;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\PatientRegistry\Enums\PacienteEstado;
use App\Domain\PatientRegistry\Models\HistoriaClinica;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\PatientRegistry\Models\PacienteDocumento;
use App\Domain\PatientRegistry\Models\PacienteIdentificacionTemporal;
use App\Domain\PatientRegistry\Services\PatientIdentityNormalizer;
use App\Domain\PatientRegistry\Services\PatientRegistryService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PatientRegistryApiTest extends TestCase
{
    use DatabaseTransactions;

    private Sede $site;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Patient registry integration tests require PostgreSQL.');
        }

        $this->site = Sede::factory()->create();
        $this->user = User::factory()->create();
        $this->grantPermissions($this->user, [
            'patients.view',
            'patients.create',
            'patients.update',
            'patients.identity.temporary',
            'patients.identity.link_emergency',
            'patients.identity.resolve',
            'patients.identity.verify',
            'patients.identity.review',
        ]);
        Sanctum::actingAs($this->user);
    }

    public function test_registration_normalizes_documents_rejects_duplicates_and_audits_reads_and_updates(): void
    {
        $payload = $this->patientPayload('12.345.678', '1-A');

        $created = $this->postJson($this->patientsUrl(), $payload)
            ->assertCreated()
            ->assertJsonPath('data.estado_identidad', 'no_verificada')
            ->assertJsonPath('data.documentos.0.numero_enmascarado', '******78')
            ->assertJsonMissingPath('data.historia_clinica');

        $patientId = (int) $created->json('data.id');
        $document = PacienteDocumento::query()->where('paciente_id', $patientId)->firstOrFail();

        $this->assertSame('12345678', $document->numero_normalizado);
        $this->assertSame('1A', $document->complemento_normalizado);
        $this->assertStringNotContainsString('12.345.678', $created->getContent());

        $this->postJson($this->patientsUrl(), $this->patientPayload('12345678', '1A'))
            ->assertStatus(409)
            ->assertJsonPath('error', 'patient_identity_conflict');

        $this->postJson($this->patientsUrl(), $this->patientPayload('12345678', '1-B'))
            ->assertStatus(409)
            ->assertJsonPath('error', 'identity_review_required');

        $distinctComplement = $this->patientPayload('12345678', '1-B');
        $distinctComplement['confirmar_coincidencia_numero_base'] = true;
        $this->postJson($this->patientsUrl(), $distinctComplement)->assertCreated();

        $secondSite = Sede::factory()->create();
        $this->addHospitalMembership($this->user, (int) $secondSite->getKey(), false);
        $createPermissionId = DB::table('permissions')
            ->where('name', 'patients.create')
            ->where('guard_name', 'web')
            ->value('id');
        DB::table('model_has_permissions')->insert([
            'permission_id' => $createPermissionId,
            'hospital_id' => $secondSite->getKey(),
            'model_type' => $this->user->getMorphClass(),
            'model_id' => $this->user->getKey(),
        ]);
        $this->postJson('/api/v1/hospitals/'.$secondSite->getKey().'/patients', $payload)
            ->assertStatus(409)
            ->assertJsonPath('error', 'patient_identity_conflict');

        $this->getJson($this->patientsUrl().'?term='.$created->json('data.codigo_paciente'))
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $documentQuery = http_build_query([
            'documento' => [
                'tipo_documento' => 'ci',
                'pais_emisor' => 'BO',
                'numero_documento' => '12345678',
                'complemento' => '1A',
            ],
        ]);
        $this->getJson($this->patientsUrl().'?'.$documentQuery)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissing(['numero_documento' => '12345678']);

        $this->patchJson($this->patientsUrl().'/'.$patientId, [
            'apellidos' => 'Apellido actualizado',
            'user_id' => 999999,
        ])->assertOk()
            ->assertJsonPath('data.apellidos', 'Apellido actualizado');

        $this->getJson($this->patientsUrl().'/'.$patientId)
            ->assertOk()
            ->assertJsonPath('data.id', $patientId)
            ->assertJsonMissingPath('data.episodios');

        $this->assertDatabaseHas('pacientes', [
            'id' => $patientId,
            'user_id' => null,
            'apellidos' => 'Apellido actualizado',
        ]);
        $this->assertDatabaseHas('accesos_historial_logs', [
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => $patientId,
            'user_id' => $this->user->getKey(),
            'accion' => 'lectura',
        ]);
        $this->assertDatabaseHas('auditoria_operaciones', [
            'hospital_id' => $this->site->getKey(),
            'actor_user_id' => $this->user->getKey(),
            'accion' => 'patient_registered',
            'entidad_id' => $patientId,
        ]);
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'patient_updated',
            'entidad_id' => $patientId,
        ]);

        $this->postJson($this->patientsUrl()."/{$patientId}/documents/{$document->getKey()}/verify")
            ->assertOk()
            ->assertJsonPath('data.estado_identidad', 'verificada');

        $this->assertNotNull($document->fresh()->verificado_en);
    }

    public function test_temporary_identity_codes_are_unique_and_resolution_keeps_clinical_history(): void
    {
        $first = $this->postJson($this->patientsUrl().'/temporary-identifications', [
            'nombres' => 'Persona provisional',
        ])->assertCreated();
        $second = $this->postJson($this->patientsUrl().'/temporary-identifications', [
            'apellidos' => 'Identidad desconocida',
        ])->assertCreated();

        $firstCode = $first->json('identificacion_temporal.codigo');
        $secondCode = $second->json('identificacion_temporal.codigo');
        $patientId = (int) $first->json('data.id');

        $this->assertNotSame($firstCode, $secondCode);
        $this->assertStringStartsWith('TMP-', $firstCode);
        $this->assertDatabaseHas('pacientes_identificaciones_temporales', [
            'hospital_id' => $this->site->getKey(),
            'codigo_temporal' => $firstCode,
            'estado' => 'activa',
        ]);
        $this->getJson($this->patientsUrl().'/temporary-identifications/'.$firstCode)
            ->assertOk()
            ->assertJsonPath('data.id', $patientId)
            ->assertJsonPath('identificacion_temporal.codigo', $firstCode);
        $this->getJson($this->patientsUrl().'?term='.$firstCode)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $patientId);

        $history = HistoriaClinica::factory()->create(['paciente_id' => $patientId]);

        $resolved = $this->postJson(
            $this->patientsUrl()."/temporary-identifications/{$firstCode}/resolve",
            [
                'nombres' => 'Nombre confirmado',
                'apellidos' => 'Apellido confirmado',
                'documento' => [
                    'tipo_documento' => 'ci',
                    'pais_emisor' => 'bo',
                    'numero_documento' => '98.765.432',
                    'complemento' => 'A-1',
                ],
            ],
        )->assertOk()
            ->assertJsonPath('data.id', $patientId)
            ->assertJsonPath('data.estado_identidad', 'verificada')
            ->assertJsonPath('identificacion_temporal.estado', 'resuelta');

        $temporary = PacienteIdentificacionTemporal::query()
            ->where('codigo_temporal', $firstCode)
            ->firstOrFail();

        $this->assertSame($patientId, (int) $temporary->resuelto_a_paciente_id);
        $this->assertSame($patientId, (int) $temporary->paciente_id);
        $this->assertNotNull($temporary->resuelta_en);
        $this->assertSame($history->getKey(), $temporary->paciente->historiaClinica->getKey());
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'temporary_identity_resolved',
            'entidad_id' => $temporary->getKey(),
        ]);
    }

    public function test_temporary_identity_can_link_to_emergency_and_merge_without_moving_history(): void
    {
        $definitive = $this->postJson($this->patientsUrl(), $this->patientPayload('55.123.456', null))
            ->assertCreated();
        $destinationId = (int) $definitive->json('data.id');

        $temporaryResponse = $this->postJson($this->patientsUrl().'/temporary-identifications', [
            'nombres' => 'Paciente sin identificar',
        ])->assertCreated();
        $sourceId = (int) $temporaryResponse->json('data.id');
        $temporaryCode = $temporaryResponse->json('identificacion_temporal.codigo');
        $history = HistoriaClinica::factory()->create(['paciente_id' => $sourceId]);
        $episode = EpisodioClinico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => $sourceId,
            'tipo' => 'emergencia',
        ]);
        $emergency = EmergenciaIngreso::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'episodio_clinico_id' => $episode->getKey(),
        ]);

        $this->postJson(
            $this->patientsUrl()."/temporary-identifications/{$temporaryCode}/emergency",
            ['emergencia_ingreso_id' => $emergency->getKey()],
        )->assertOk()
            ->assertJsonPath('identificacion_temporal.emergencia_asociada', true);

        $this->postJson(
            $this->patientsUrl()."/temporary-identifications/{$temporaryCode}/resolve",
            [
                'documento' => [
                    'tipo_documento' => 'ci',
                    'pais_emisor' => 'BO',
                    'numero_documento' => '55123456',
                ],
            ],
        )->assertOk()
            ->assertJsonPath('data.id', $destinationId);

        $source = Paciente::query()->findOrFail($sourceId);
        $temporary = PacienteIdentificacionTemporal::query()
            ->where('codigo_temporal', $temporaryCode)
            ->firstOrFail();

        $this->assertSame(PacienteEstado::Fusionado, $source->estado);
        $this->assertSame($destinationId, (int) $source->fusionado_en_paciente_id);
        $this->assertSame($destinationId, (int) $temporary->resuelto_a_paciente_id);
        $this->assertSame($sourceId, (int) $episode->fresh()->paciente_id);
        $this->assertSame($history->getKey(), $source->historiaClinica->getKey());
        $this->assertSame($emergency->getKey(), (int) $temporary->fresh()->emergencia_ingreso_id);
        $this->assertSame($temporary->getKey(), (int) $emergency->fresh()->identificacionTemporal->getKey());
    }

    public function test_foreign_document_formats_and_invalid_identity_inputs_are_handled_without_assuming_numeric_ids(): void
    {
        $this->postJson($this->patientsUrl(), [
            'nombres' => 'Paciente extranjero',
            'documento' => [
                'tipo_documento' => 'pasaporte',
                'pais_emisor' => 'us',
                'numero_documento' => 'ab-00 12',
            ],
        ])->assertCreated();

        $passport = PacienteDocumento::query()->where('tipo_documento', 'pasaporte')->firstOrFail();
        $this->assertSame('AB0012', $passport->numero_normalizado);
        $this->assertSame('US', $passport->pais_emisor);

        $this->postJson($this->patientsUrl(), [
            'documento' => [
                'tipo_documento' => 'ci',
                'pais_emisor' => 'US',
                'numero_documento' => '12345678',
            ],
        ])->assertUnprocessable();

        $this->postJson($this->patientsUrl(), [
            'nombres' => 'Fecha futura',
            'fecha_nacimiento' => now()->addDay()->toDateString(),
            'documento' => [
                'tipo_documento' => 'otro',
                'pais_emisor' => 'BO',
                'numero_documento' => 'DOC-INVALIDO',
            ],
        ])->assertUnprocessable();

        $this->postJson($this->patientsUrl(), [
            'nombres' => 'Documento inválido',
            'documento' => [
                'tipo_documento' => 'otro',
                'pais_emisor' => 'BO',
                'numero_documento' => '///',
            ],
        ])->assertUnprocessable();

        $this->postJson($this->patientsUrl(), [
            'nombres' => 'CI no numérico',
            'documento' => [
                'tipo_documento' => 'ci',
                'pais_emisor' => 'BO',
                'numero_documento' => 'CI-123456',
            ],
        ])->assertUnprocessable();
    }

    public function test_site_permissions_are_required_and_advisory_locks_serialize_same_identity(): void
    {
        $unauthorized = User::factory()->create();
        $this->addHospitalMembership($unauthorized);
        Sanctum::actingAs($unauthorized);

        $this->getJson($this->patientsUrl().'?term=test')->assertForbidden();

        $creator = User::factory()->create();
        $this->grantPermissions($creator, ['patients.create']);
        Sanctum::actingAs($creator);
        $reviewRequired = $this->patientPayload('77.765.432', 'C');
        $reviewRequired['confirmar_coincidencia_numero_base'] = true;
        $this->postJson($this->patientsUrl(), $reviewRequired)->assertForbidden();

        Sanctum::actingAs($this->user);
        $payload = $this->patientPayload('77.765.432', 'B');
        $normalized = app(PatientIdentityNormalizer::class)->normalize($payload['documento']);
        app(PatientRegistryService::class)->register(
            (int) $this->site->getKey(),
            $payload,
            $this->user,
        );

        $lockKey = implode('|', [
            $normalized['tipo_documento'],
            $normalized['pais_emisor'],
            $normalized['numero_normalizado'],
            $normalized['complemento_normalizado'],
        ]);
        config(['database.connections.identity_probe' => config('database.connections.'.DB::getDefaultConnection())]);
        DB::purge('identity_probe');
        $probe = DB::connection('identity_probe');
        $lock = $probe->selectOne(
            'SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0)) AS acquired',
            [$lockKey],
        );

        $this->assertContains($lock->acquired, [false, 'f', '0', 0]);
        $this->postJson($this->patientsUrl(), $payload)
            ->assertStatus(409)
            ->assertJsonPath('error', 'patient_identity_conflict');
    }

    public function test_sanctum_token_is_required_for_patient_endpoints(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson($this->patientsUrl().'?term=missing')->assertUnauthorized();

        $token = $this->user->createToken('patient-registry-test')->plainTextToken;
        $this->withToken($token)
            ->getJson($this->patientsUrl().'?term=missing')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    private function patientsUrl(): string
    {
        return '/api/v1/hospitals/'.$this->site->getKey().'/patients';
    }

    /**
     * @return array<string, mixed>
     */
    private function patientPayload(string $number, ?string $complement): array
    {
        return [
            'nombres' => 'Paciente ficticio',
            'apellidos' => 'Prueba',
            'fecha_nacimiento' => '1990-01-02',
            'documento' => [
                'tipo_documento' => 'ci',
                'pais_emisor' => 'BO',
                'numero_documento' => $number,
                'complemento' => $complement,
            ],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    private function grantPermissions(User $user, array $permissions): void
    {
        $this->addHospitalMembership($user);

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

    private function addHospitalMembership(User $user, ?int $hospitalId = null, bool $isPrimary = true): void
    {
        DB::table('usuario_sedes')->insert([
            'user_id' => $user->getKey(),
            'hospital_id' => $hospitalId ?? $this->site->getKey(),
            'es_principal' => $isPrimary,
            'estado' => 'activo',
            'asignado_en' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
