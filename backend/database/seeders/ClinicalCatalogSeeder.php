<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\Sede;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Diagnostics\Models\CatalogoEstudio;
use App\Domain\Finance\Models\Caja;
use App\Domain\Finance\Models\ServicioTarifa;
use App\Domain\PatientRegistry\Models\CatalogoDiagnostico;
use App\Domain\Pharmacy\Models\CategoriaMedicamento;
use App\Domain\Pharmacy\Models\Medicamento;
use App\Domain\Pharmacy\Models\PresentacionMedicamento;

class ClinicalCatalogSeeder extends DemoSeeder
{
    public function run(): void
    {
        $this->ensureNotProduction();

        $site = Sede::query()->where('codigo', 'HX-DEMO')->firstOrFail();
        $clinicalService = ServicioHospitalario::query()
            ->where('hospital_id', $site->getKey())->where('codigo', 'CONSULTA')->firstOrFail();

        $this->upsertRecord(CatalogoDiagnostico::class, [
            'sistema_codificacion' => 'hospital-x-demo',
            'codigo' => 'DEMO-DX-001',
        ], [
            'diagnostico_padre_id' => null,
            'descripcion' => 'Registro diagnóstico ficticio para pruebas; sin significado clínico.',
            'activo' => true,
        ]);

        $this->upsertRecord(CatalogoEstudio::class, [
            'sistema_codificacion' => 'hospital-x-demo',
            'codigo' => 'DEMO-LAB-001',
        ], [
            'nombre' => 'Estudio de laboratorio ficticio',
            'tipo' => 'laboratorio',
            'descripcion' => 'Catálogo sintético; no corresponde a una prueba clínica.',
            'requiere_ayuno' => false,
            'activo' => true,
        ]);

        $this->upsertRecord(CatalogoEstudio::class, [
            'sistema_codificacion' => 'hospital-x-demo',
            'codigo' => 'DEMO-IMG-001',
        ], [
            'nombre' => 'Estudio de imagen ficticio',
            'tipo' => 'imagen',
            'descripcion' => 'Catálogo sintético; no corresponde a un estudio clínico.',
            'requiere_ayuno' => false,
            'activo' => true,
        ]);

        $category = $this->upsertRecord(CategoriaMedicamento::class, ['codigo' => 'DEMO-CAT'], [
            'nombre' => 'Categoría farmacéutica de demostración',
            'activa' => true,
        ]);

        $medicine = $this->upsertRecord(Medicamento::class, ['codigo' => 'DEMO-MED-001'], [
            'categoria_medicamento_id' => $category->getKey(),
            'nombre_generico' => 'Producto ficticio de demostración',
            'nombre_comercial' => 'No usar - solo pruebas',
            'principio_activo' => 'Sustancia sintética de prueba',
            'controlado' => false,
            'activo' => true,
        ]);

        $this->upsertRecord(PresentacionMedicamento::class, [
            'medicamento_id' => $medicine->getKey(),
            'forma_farmaceutica' => 'unidad de prueba',
            'concentracion' => 'DEMO-0',
            'unidad_dispensacion' => 'unidad',
        ], ['activa' => true]);

        $this->upsertRecord(ServicioTarifa::class, [
            'hospital_id' => $site->getKey(),
            'codigo_tarifa' => 'DEMO-CONSULTA-001',
        ], [
            'servicio_hospitalario_id' => $clinicalService->getKey(),
            'estudio_id' => null,
            'descripcion' => 'Tarifa ficticia de demostración',
            'precio' => 1.00,
            'moneda' => 'BOB',
            'vigente_desde' => now()->toDateString(),
            'vigente_hasta' => null,
            'activa' => true,
        ]);

        $this->upsertRecord(Caja::class, [
            'hospital_id' => $site->getKey(),
            'codigo' => 'CAJA-DEMO',
        ], [
            'nombre' => 'Caja ficticia de demostración',
            'estado' => 'activa',
        ]);
    }
}
