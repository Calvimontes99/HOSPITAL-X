<?php

namespace Tests\Feature;

use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Administration\Models\Sede;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Diagnostics\Models\CatalogoEstudio;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Diagnostics\Models\OrdenMedicaItem;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DiagnosticWorkflowApiTest extends TestCase
{
    use DatabaseTransactions;

    private Sede $site;

    private User $staffUser;

    private EpisodioClinico $episode;

    private ServicioHospitalario $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Diagnostic workflow integration tests require PostgreSQL.');
        }

        $this->site = Sede::factory()->create();
        $this->staffUser = User::factory()->create();
        $this->grantPermissions($this->staffUser, [
            'clinical.read',
            'clinical.write',
            'diagnostics.manage',
            'diagnostics.laboratory.manage',
            'diagnostics.laboratory.verify',
            'diagnostics.imaging.manage',
            'diagnostics.imaging.sign',
            'diagnostics.files.manage',
            'diagnostics.files.read',
        ]);
        $staff = PersonalHospitalario::factory()->create([
            'hospital_id' => $this->site->getKey(),
            'user_id' => $this->staffUser->getKey(),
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

        Sanctum::actingAs($this->staffUser);
    }

    public function test_laboratory_samples_results_amendments_and_hce_are_traceable(): void
    {
        $item = $this->createOrderItem('laboratorio');
        $laboratoryOrderId = $this->postJson($this->url('/diagnostics/laboratory/order-items/'.$item->getKey().'/receive'))
            ->assertCreated()
            ->json('data.id');

        $samplePayload = ['tipo_muestra' => 'suero sintético', 'idempotency_key' => 'sample-key-0001'];
        $sampleResponse = $this->postJson($this->url('/diagnostics/laboratory/orders/'.$laboratoryOrderId.'/samples'), $samplePayload)
            ->assertCreated();
        $sampleId = $sampleResponse->json('data.id');
        $this->assertNotEmpty($sampleResponse->json('data.codigo_barras'));
        $this->postJson($this->url('/diagnostics/laboratory/orders/'.$laboratoryOrderId.'/samples'), $samplePayload)
            ->assertOk()
            ->assertJsonPath('data.id', $sampleId);
        $this->postJson($this->url('/diagnostics/laboratory/samples/'.$sampleId.'/receive'))->assertOk();
        $this->postJson($this->url('/diagnostics/laboratory/samples/'.$sampleId.'/process'))
            ->assertOk()
            ->assertJsonPath('data.estado', 'procesada');

        $resultPayload = [
            'muestra_id' => $sampleId,
            'analito' => 'analito de prueba',
            'valor_textual' => 'resultado sintético',
            'anormalidad' => 'no_aplica',
            'idempotency_key' => 'result-key-0001',
        ];
        $resultResponse = $this->postJson($this->url('/diagnostics/laboratory/orders/'.$laboratoryOrderId.'/results'), $resultPayload)
            ->assertCreated();
        $resultId = $resultResponse->json('data.id');
        $this->getJson($this->url('/patients/'.$this->episode->paciente_id.'/clinical-record?motivo_acceso=Validación de resultado pendiente.'))
            ->assertOk()
            ->assertJsonPath('data.episodios.0.consultas.0.ordenes.0.resultados_diagnosticos.0.laboratorio.resultados_verificados', []);
        $this->postJson($this->url('/diagnostics/laboratory/orders/'.$laboratoryOrderId.'/results'), $resultPayload)
            ->assertOk()
            ->assertJsonPath('data.id', $resultId);

        $this->postJson($this->url('/diagnostics/laboratory/results/'.$resultId.'/finalize'))
            ->assertOk()
            ->assertJsonPath('data.estado', 'final');
        $this->postJson($this->url('/diagnostics/laboratory/results/'.$resultId.'/verify'))
            ->assertOk()
            ->assertJsonPath('data.estado', 'verificado');

        $amendmentId = $this->postJson($this->url('/diagnostics/laboratory/results/'.$resultId.'/amendments'), [
            'analito' => 'analito de prueba',
            'valor_textual' => 'resultado sintético corregido',
            'anormalidad' => 'no_aplica',
            'motivo_enmienda' => 'Corrección de dato ficticio.',
        ])->assertCreated()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.enmienda_de_id', $resultId)
            ->json('data.id');

        $this->postJson($this->url('/diagnostics/laboratory/results/'.$amendmentId.'/finalize'))->assertOk();
        $this->postJson($this->url('/diagnostics/laboratory/results/'.$amendmentId.'/verify'))->assertOk();
        $this->getJson($this->url('/diagnostics/laboratory/patients/'.$this->episode->paciente_id.'/history'))
            ->assertOk()
            ->assertJsonCount(2, 'data.0.resultados')
            ->assertJsonFragment(['id' => $amendmentId, 'version' => 2]);

        $this->getJson($this->url('/patients/'.$this->episode->paciente_id.'/clinical-record?motivo_acceso=Revisión diagnóstica de prueba.'))
            ->assertOk()
            ->assertJsonPath('data.episodios.0.consultas.0.ordenes.0.resultados_diagnosticos.0.laboratorio.resultados_verificados.0.valor_textual', 'resultado sintético corregido');

        $this->assertDatabaseHas('muestras_laboratorio', [
            'id' => $sampleId,
            'estado' => 'procesada',
            'procesada_por_personal_id' => PersonalHospitalario::query()->where('user_id', $this->staffUser->getKey())->value('id'),
        ]);
        $this->assertDatabaseHas('resultados_laboratorio', [
            'id' => $resultId,
            'estado' => 'verificado',
            'valor_textual' => 'resultado sintético',
        ]);
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'laboratory_sample_processed',
            'entidad_id' => $sampleId,
        ]);
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'laboratory_result_verified',
            'entidad_id' => $amendmentId,
        ]);
    }

    public function test_imaging_reports_are_immutable_versioned_and_files_are_private(): void
    {
        Storage::fake('local');
        $item = $this->createOrderItem('imagen');
        $imagingOrderId = $this->postJson($this->url('/diagnostics/imaging/order-items/'.$item->getKey().'/receive'), [
            'modalidad' => 'radiografía sintética',
            'region_anatomica' => 'región de prueba',
        ])->assertCreated()->json('data.id');

        $this->postJson($this->url('/diagnostics/imaging/orders/'.$imagingOrderId.'/schedule'), [
            'programada_en' => now()->addHour()->toIso8601String(),
        ])->assertOk();
        $this->postJson($this->url('/diagnostics/imaging/orders/'.$imagingOrderId.'/start'))->assertOk();
        $this->postJson($this->url('/diagnostics/imaging/orders/'.$imagingOrderId.'/complete'))
            ->assertOk()
            ->assertJsonPath('data.completada_por_personal_id', PersonalHospitalario::query()->where('user_id', $this->staffUser->getKey())->value('id'));

        $reportPayload = [
            'hallazgos' => 'Hallazgo sintético de prueba.',
            'impresion_diagnostica' => 'Impresión documentada para prueba.',
        ];
        $reportId = $this->postJson($this->url('/diagnostics/imaging/orders/'.$imagingOrderId.'/reports'), $reportPayload)
            ->assertCreated()
            ->json('data.id');
        $this->getJson($this->url('/patients/'.$this->episode->paciente_id.'/clinical-record?motivo_acceso=Validación de informe pendiente.'))
            ->assertOk()
            ->assertJsonPath('data.episodios.0.consultas.0.ordenes.0.resultados_diagnosticos.0.imagen.informe_firmado', null);
        $this->postJson($this->url('/diagnostics/imaging/reports/'.$reportId.'/sign'))
            ->assertOk()
            ->assertJsonPath('data.estado', 'firmado');
        $this->patchJson($this->url('/diagnostics/imaging/reports/'.$reportId), [
            'hallazgos' => 'No se debe sobrescribir.',
            'impresion_diagnostica' => 'El informe ya está firmado.',
        ])->assertStatus(409);

        $amendmentId = $this->postJson($this->url('/diagnostics/imaging/reports/'.$reportId.'/amendments'), [
            'hallazgos' => 'Hallazgo corregido de prueba.',
            'impresion_diagnostica' => 'Impresión corregida documentada.',
            'motivo_enmienda' => 'Corrección trazable sintética.',
        ])->assertCreated()
            ->assertJsonPath('data.version', 2)
            ->json('data.id');
        $this->postJson($this->url('/diagnostics/imaging/reports/'.$amendmentId.'/sign'))->assertOk();

        $upload = UploadedFile::fake()->createWithContent('informe.pdf', "%PDF-1.4\nDocumento sintético de prueba\n%%EOF");
        $file = $this->postJson($this->url('/diagnostic-order-items/'.$item->getKey().'/files'), [
            'archivo' => $upload,
        ])->assertCreated();
        $fileId = $file->json('data.id');
        $path = DB::table('archivos_medicos')->where('id', $fileId)->value('ruta');
        $this->assertStringStartsWith('diagnostics/'.$this->site->getKey().'/', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertNotSame('Documento sintético de prueba', Storage::disk('local')->get($path));

        $this->get($this->url('/diagnostic-files/'.$fileId.'/download'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSeeText('Documento sintético de prueba');
        $this->getJson($this->url('/patients/'.$this->episode->paciente_id.'/clinical-record?motivo_acceso=Consulta de imagen de prueba.'))
            ->assertOk()
            ->assertJsonPath('data.episodios.0.consultas.0.ordenes.0.resultados_diagnosticos.0.imagen.informe_firmado.hallazgos', 'Hallazgo corregido de prueba.')
            ->assertJsonPath('data.episodios.0.consultas.0.ordenes.0.resultados_diagnosticos.0.imagen.informe_firmado.archivos.0.id', $fileId);

        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'imaging_report_signed',
            'entidad_id' => $amendmentId,
        ]);
        $this->assertDatabaseHas('auditoria_operaciones', [
            'accion' => 'diagnostic_file_downloaded',
            'entidad_id' => $fileId,
        ]);

        $unauthorized = User::factory()->create();
        $this->grantPermissions($unauthorized, []);
        Sanctum::actingAs($unauthorized);
        $this->getJson($this->url('/diagnostic-files/'.$fileId.'/download'))->assertForbidden();
        Sanctum::actingAs($this->staffUser);

        $this->expectException(QueryException::class);
        DB::table('resultados_imagen')->where('id', $amendmentId)->update([
            'hallazgos' => 'Una actualización directa también debe rechazarse.',
        ]);
    }

    public function test_rejected_samples_require_a_reason_and_cannot_receive_results(): void
    {
        $item = $this->createOrderItem('laboratorio');
        $orderId = $this->postJson($this->url('/diagnostics/laboratory/order-items/'.$item->getKey().'/receive'))
            ->assertCreated()
            ->json('data.id');
        $sampleId = $this->postJson($this->url('/diagnostics/laboratory/orders/'.$orderId.'/samples'), [
            'tipo_muestra' => 'muestra sintética',
            'idempotency_key' => 'rejected-sample-01',
        ])->assertCreated()->json('data.id');

        $this->postJson($this->url('/diagnostics/laboratory/samples/'.$sampleId.'/reject'), [
            'motivo_rechazo' => 'Incidencia sintética documentada.',
        ])->assertOk()
            ->assertJsonPath('data.estado', 'rechazada')
            ->assertJsonPath('data.motivo_rechazo', 'Incidencia sintética documentada.');

        $this->postJson($this->url('/diagnostics/laboratory/orders/'.$orderId.'/samples'), [
            'tipo_muestra' => 'tipo distinto',
            'idempotency_key' => 'rejected-sample-01',
        ])->assertStatus(409);
        $this->postJson($this->url('/diagnostics/laboratory/orders/'.$orderId.'/results'), [
            'muestra_id' => $sampleId,
            'analito' => 'analito de prueba',
            'valor_textual' => 'resultado inválido',
            'anormalidad' => 'no_aplica',
        ])->assertStatus(409);

        $this->assertDatabaseHas('muestras_laboratorio', [
            'id' => $sampleId,
            'estado' => 'rechazada',
            'motivo_rechazo' => 'Incidencia sintética documentada.',
        ]);
        $this->assertDatabaseMissing('resultados_laboratorio', [
            'orden_laboratorio_id' => $orderId,
            'muestra_id' => $sampleId,
        ]);
    }

    public function test_diagnostic_access_is_denied_without_permission_or_site_membership(): void
    {
        $unauthorized = User::factory()->create();
        $this->grantPermissions($unauthorized, []);
        Sanctum::actingAs($unauthorized);
        $this->getJson($this->url('/diagnostics/laboratory/orders'))->assertForbidden();

        Sanctum::actingAs($this->staffUser);
        $otherSite = Sede::factory()->create();
        $this->getJson('/api/v1/hospitals/'.$otherSite->getKey().'/diagnostics/laboratory/orders')
            ->assertForbidden();
    }

    private function createOrderItem(string $type): OrdenMedicaItem
    {
        $study = new CatalogoEstudio;
        $study->forceFill([
            'sistema_codificacion' => 'local-test',
            'codigo' => 'DIAG-'.Str::upper(Str::random(10)),
            'nombre' => 'Estudio sintético de '.$type,
            'tipo' => $type,
            'activo' => true,
        ])->save();
        $consultationId = $this->postJson($this->url('/episodes/'.$this->episode->getKey().'/consultations'), [
            'servicio_hospitalario_id' => $this->service->getKey(),
            'tipo' => 'consulta',
            'motivo_consulta' => 'Atención sintética para prueba diagnóstica.',
        ])->assertCreated()->json('data.atributos.id');
        $this->postJson($this->url('/consultations/'.$consultationId.'/diagnostic-orders'), [
            'items' => [['estudio_id' => $study->getKey()]],
        ])->assertCreated();

        $medicalOrder = OrdenMedica::query()
            ->where('consulta_medica_id', $consultationId)
            ->firstOrFail();

        return $medicalOrder->items()->firstOrFail();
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
