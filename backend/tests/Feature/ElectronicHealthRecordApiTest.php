<?php

namespace Tests\Feature;

use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Administration\Models\Sede;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Models\EvolucionMedica;
use App\Domain\Diagnostics\Models\CatalogoEstudio;
use App\Domain\PatientRegistry\Models\CatalogoDiagnostico;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ElectronicHealthRecordApiTest extends TestCase
{
    use DatabaseTransactions;

    private Sede $site;

    private User $doctorUser;

    private EpisodioClinico $episode;

    private ServicioHospitalario $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('HCE integration tests require PostgreSQL.');
        }

        $this->site = Sede::factory()->create();
        $this->doctorUser = User::factory()->create();
        $this->grantPermissions($this->doctorUser, ['clinical.read', 'clinical.write']);
        $staff = PersonalHospitalario::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'user_id' => $this->doctorUser->getKey(),
        ]);
        Medico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'personal_hospitalario_id' => $staff->getKey(),
        ]);
        $this->service = ServicioHospitalario::factory()->create([
            'hospital_id' => $this->site->getKey(),
        ]);
        $patient = Paciente::factory()->create();
        $this->episode = EpisodioClinico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => $patient->getKey(),
            'estado' => 'abierto',
        ]);
        Sanctum::actingAs($this->doctorUser);
    }

    public function test_patient_record_soap_signature_amendment_and_audit_are_linked(): void
    {
        $recordUrl = $this->url('/patients/'.$this->episode->paciente_id.'/clinical-record');
        $this->postJson($recordUrl.'/antecedents', [
            'tipo' => 'quirurgico',
            'descripcion' => 'Antecedente ficticio documentado.',
        ])->assertCreated();
        $this->postJson($recordUrl.'/allergies', [
            'sustancia' => 'Sustancia de prueba',
            'reaccion' => 'Reacción ficticia',
            'severidad' => 'moderada',
        ])->assertCreated();

        $consultation = $this->postJson($this->url('/episodes/'.$this->episode->getKey().'/consultations'), [
            'servicio_hospitalario_id' => $this->service->getKey(),
            'tipo' => 'consulta',
            'motivo_consulta' => 'Motivo sintético de prueba.',
        ])->assertCreated()->json('data.atributos.id');

        $soap = [
            'soap_subjetivo' => 'Relato ficticio.',
            'soap_objetivo' => 'Hallazgos sintéticos.',
            'soap_evaluacion' => 'Evaluación documentada por el profesional.',
            'soap_plan' => 'Plan de prueba indicado por el profesional.',
        ];
        $this->postJson($this->url('/consultations/'.$consultation.'/notes'), [
            'soap_subjetivo' => 'Relato incompleto.',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['soap_objetivo', 'soap_evaluacion', 'soap_plan']);
        $noteId = $this->postJson($this->url('/consultations/'.$consultation.'/notes'), $soap)
            ->assertCreated()
            ->assertJsonPath('data.estado', 'borrador')
            ->json('data.id');
        $soap['soap_subjetivo'] = 'Relato ficticio actualizado en borrador.';
        $this->patchJson($this->url('/clinical-notes/'.$noteId), $soap)
            ->assertOk()
            ->assertJsonPath('data.soap.subjetivo', $soap['soap_subjetivo']);

        $this->postJson($this->url('/clinical-notes/'.$noteId.'/sign'))
            ->assertOk()
            ->assertJsonPath('data.estado', 'firmada');
        $this->postJson($this->url('/clinical-notes/'.$noteId.'/amendments'), [
            'motivo' => 'Corrección de prueba trazable.',
            'contenido' => 'Adenda incompleta.',
            'soap_subjetivo' => 'Solo una parte del SOAP.',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['soap_objetivo', 'soap_evaluacion', 'soap_plan']);
        $this->postJson($this->url('/clinical-notes/'.$noteId.'/amendments'), [
            'motivo' => 'Corrección de prueba trazable.',
            'contenido' => 'Adenda sin sobrescribir la nota original.',
        ])->assertCreated()
            ->assertJsonPath('data.estado', 'enmienda')
            ->assertJsonPath('data.enmienda_de_id', $noteId);
        $this->postJson($this->url('/consultations/'.$consultation.'/complete'))
            ->assertOk()
            ->assertJsonPath('data.atributos.estado', 'completada');

        $record = $this->getJson($recordUrl.'?motivo_acceso=Revisión asistencial de prueba.')
            ->assertOk()
            ->assertJsonPath('data.paciente.id', $this->episode->paciente_id)
            ->assertJsonCount(1, 'data.antecedentes')
            ->assertJsonCount(1, 'data.alergias')
            ->assertJsonPath('data.episodios.0.consultas.0.notas.0.id', $noteId)
            ->assertJsonPath('data.episodios.0.consultas.0.notas.0.soap.subjetivo', $soap['soap_subjetivo'])
            ->assertJsonMissingPath('data.paciente.documentos');

        $original = EvolucionMedica::query()->findOrFail($noteId);
        $this->assertSame('firmada', $original->estado);
        $this->assertSame($soap['soap_subjetivo'], $original->soap_subjetivo);
        $this->assertSame(2, EvolucionMedica::query()->where('consulta_medica_id', $consultation)->count());
        $this->assertDatabaseHas('accesos_historial_logs', [
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => $this->episode->paciente_id,
            'recurso_tipo' => 'historia_clinica',
            'accion' => 'lectura',
            'motivo' => 'Revisión asistencial de prueba.',
        ]);
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'clinical_note_signed',
            'entidad_id' => $noteId,
        ]);
        $this->assertSame($noteId, $record->json('data.episodios.0.consultas.0.notas.0.id'));
        $this->assertSame('firmada', $record->json('data.episodios.0.consultas.0.notas.0.estado'));
    }

    public function test_temporary_identity_history_remains_visible_after_patient_merge(): void
    {
        $canonicalPatient = Paciente::query()->findOrFail($this->episode->paciente_id);
        $mergedPatient = Paciente::factory()->create([
            'estado' => 'fusionado',
            'estado_identidad' => 'temporal',
            'fusionado_en_paciente_id' => $canonicalPatient->getKey(),
        ]);
        EpisodioClinico::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'paciente_id' => $mergedPatient->getKey(),
            'estado' => 'abierto',
        ]);

        $this->getJson($this->url('/patients/'.$canonicalPatient->getKey().'/clinical-record'))
            ->assertOk()
            ->assertJsonCount(2, 'data.episodios')
            ->assertJsonPath('data.paciente.id', $canonicalPatient->getKey());
    }

    public function test_database_rejects_mutation_of_signed_clinical_note(): void
    {
        $consultation = $this->postJson($this->url('/episodes/'.$this->episode->getKey().'/consultations'), [
            'servicio_hospitalario_id' => $this->service->getKey(),
        ])->assertCreated()->json('data.atributos.id');
        $noteId = $this->postJson($this->url('/consultations/'.$consultation.'/notes'), [
            'soap_subjetivo' => 'S.',
            'soap_objetivo' => 'O.',
            'soap_evaluacion' => 'A.',
            'soap_plan' => 'P.',
        ])->assertCreated()->json('data.id');
        $this->postJson($this->url('/clinical-notes/'.$noteId.'/sign'))->assertOk();

        $this->expectException(QueryException::class);
        DB::table('evoluciones_medicas')->where('id', $noteId)->update(['soap_plan' => 'Sobrescrito']);
    }

    public function test_diagnoses_orders_and_prescriptions_use_existing_active_catalogs(): void
    {
        $consultation = $this->postJson($this->url('/episodes/'.$this->episode->getKey().'/consultations'), [
            'servicio_hospitalario_id' => $this->service->getKey(),
        ])->assertCreated()->json('data.atributos.id');

        $diagnosisCatalog = new CatalogoDiagnostico;
        $diagnosisCatalog->forceFill([
            'sistema_codificacion' => 'local-test',
            'codigo' => 'TEST-HCE-1',
            'descripcion' => 'Diagnóstico ficticio de prueba',
            'activo' => true,
        ])->save();
        $this->postJson($this->url('/consultations/'.$consultation.'/diagnoses'), [
            'catalogo_diagnostico_id' => $diagnosisCatalog->getKey(),
            'es_principal' => true,
            'certeza' => 'presuntivo',
        ])->assertCreated()->assertJsonPath('data.atributos.es_principal', true);

        $study = new CatalogoEstudio;
        $study->forceFill([
            'sistema_codificacion' => 'local-test',
            'codigo' => 'TEST-STUDY-1',
            'nombre' => 'Estudio ficticio',
            'tipo' => 'laboratorio',
            'activo' => true,
        ])->save();
        $this->postJson($this->url('/consultations/'.$consultation.'/diagnostic-orders'), [
            'items' => [['estudio_id' => $study->getKey()]],
        ])->assertCreated()->assertJsonPath('data.atributos.estado', 'ordenada');

        $presentation = PresentacionMedicamento::factory()->create(['activa' => true]);
        $this->postJson($this->url('/consultations/'.$consultation.'/prescriptions'), [
            'items' => [[
                'presentacion_medicamento_id' => $presentation->getKey(),
                'dosis' => 1,
                'unidad_dosis' => 'unidad',
                'via_administracion' => 'oral',
                'frecuencia' => 'según indicación',
                'duracion_dias' => 2,
                'cantidad_prescrita' => 2,
            ]],
        ])->assertCreated()->assertJsonPath('data.atributos.estado', 'firmada');
    }

    public function test_hce_endpoints_enforce_clinical_permissions_and_site_context(): void
    {
        $unauthorized = User::factory()->create();
        Sanctum::actingAs($unauthorized);
        $this->getJson($this->url('/patients/'.$this->episode->paciente_id.'/clinical-record'))
            ->assertForbidden();

        Sanctum::actingAs($this->doctorUser);
        $otherSite = Sede::factory()->create();
        $this->getJson('/api/v1/hospitals/'.$otherSite->getKey().'/patients/'.$this->episode->paciente_id.'/clinical-record')
            ->assertForbidden();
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
        DB::table('usuario_sedes')->insert([
            'user_id' => $user->getKey(),
            'hospital_id' => $this->site->getKey(),
            'es_principal' => true,
            'estado' => 'activo',
            'asignado_en' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissions as $permission) {
            $permissionId = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');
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
}
