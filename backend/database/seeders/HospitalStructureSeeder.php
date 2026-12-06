<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\Cama;
use App\Domain\Administration\Models\Consultorio;
use App\Domain\Administration\Models\Departamento;
use App\Domain\Administration\Models\Especialidad;
use App\Domain\Administration\Models\Habitacion;
use App\Domain\Administration\Models\Sede;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\ColaAtencion;
use App\Domain\Admissions\Models\ConfiguracionTurno;
use App\Domain\Admissions\Models\PantallaDigital;
use Illuminate\Support\Facades\DB;

class HospitalStructureSeeder extends DemoSeeder
{
    public function run(): void
    {
        $this->ensureNotProduction();

        $site = $this->upsertRecord(Sede::class, ['codigo' => 'HX-DEMO'], [
            'nombre' => 'Hospital X - Sede de demostración',
            'zona_horaria' => 'America/La_Paz',
            'estado' => 'activa',
        ]);

        $departments = [];
        foreach ([
            'CLIN' => 'Atención clínica',
            'DIAG' => 'Diagnóstico',
            'FARM' => 'Farmacia',
            'HOSP' => 'Internación',
            'ADMIN' => 'Administración',
        ] as $code => $name) {
            $departments[$code] = $this->upsertRecord(Departamento::class, [
                'hospital_id' => $site->getKey(),
                'codigo' => $code,
            ], [
                'nombre' => $name,
                'estado' => 'activo',
            ]);
        }

        $services = [];
        foreach ([
            'EMERGENCIA' => ['department' => 'CLIN', 'name' => 'Emergencia de demostración', 'type' => 'emergencia'],
            'CONSULTA' => ['department' => 'CLIN', 'name' => 'Consulta de demostración', 'type' => 'clinico'],
            'LAB' => ['department' => 'DIAG', 'name' => 'Laboratorio de demostración', 'type' => 'diagnostico'],
            'IMG' => ['department' => 'DIAG', 'name' => 'Imágenes de demostración', 'type' => 'diagnostico'],
            'FARMACIA' => ['department' => 'FARM', 'name' => 'Farmacia de demostración', 'type' => 'farmacia'],
            'INTERNACION' => ['department' => 'HOSP', 'name' => 'Internación de demostración', 'type' => 'clinico'],
            'CAJA' => ['department' => 'ADMIN', 'name' => 'Caja de demostración', 'type' => 'administrativo'],
        ] as $code => $definition) {
            $services[$code] = $this->upsertRecord(ServicioHospitalario::class, [
                'hospital_id' => $site->getKey(),
                'codigo' => $code,
            ], [
                'departamento_id' => $departments[$definition['department']]->getKey(),
                'nombre' => $definition['name'],
                'tipo' => $definition['type'],
                'estado' => 'activo',
            ]);
        }

        $queues = [];
        foreach ([
            'EMG' => ['service' => 'EMERGENCIA', 'name' => 'Turnos de emergencia'],
            'CONS' => ['service' => 'CONSULTA', 'name' => 'Turnos de consulta'],
            'LAB' => ['service' => 'LAB', 'name' => 'Turnos de laboratorio'],
        ] as $code => $definition) {
            $queues[$code] = $this->upsertRecord(ColaAtencion::class, [
                'hospital_id' => $site->getKey(),
                'codigo' => $code,
            ], [
                'servicio_hospitalario_id' => $services[$definition['service']]->getKey(),
                'nombre' => $definition['name'],
                'estado' => 'activa',
            ]);

            $this->firstOrCreateRecord(ConfiguracionTurno::class, [
                'hospital_id' => $site->getKey(),
                'cola_atencion_id' => $queues[$code]->getKey(),
            ], [
                'prefijo' => $code,
                'reinicio' => 'diario',
                'siguiente_numero' => 1,
            ]);
        }

        $screen = $this->upsertRecord(PantallaDigital::class, [
            'hospital_id' => $site->getKey(),
            'codigo' => 'PANTALLA-DEMO',
        ], [
            'nombre' => 'Pantalla pública de demostración',
            'ubicacion' => 'Área de espera',
            'estado' => 'activa',
            'configuracion' => json_encode(['idioma' => 'es', 'modo' => 'demostracion'], JSON_THROW_ON_ERROR),
        ]);

        foreach ([$queues['EMG'], $queues['CONS'], $queues['LAB']] as $queue) {
            DB::table('pantallas_servicios')->updateOrInsert([
                'hospital_id' => $site->getKey(),
                'pantalla_digital_id' => $screen->getKey(),
                'cola_atencion_id' => $queue->getKey(),
            ], []);
        }

        $office = $this->upsertRecord(Consultorio::class, [
            'hospital_id' => $site->getKey(),
            'codigo' => 'CONS-DEMO',
        ], [
            'departamento_id' => $departments['CLIN']->getKey(),
            'servicio_hospitalario_id' => $services['CONSULTA']->getKey(),
            'nombre' => 'Consultorio de demostración',
            'estado' => 'activo',
        ]);

        $room = $this->upsertRecord(Habitacion::class, [
            'hospital_id' => $site->getKey(),
            'codigo' => 'HAB-DEMO',
        ], [
            'departamento_id' => $departments['HOSP']->getKey(),
            'nombre' => 'Habitación de demostración',
            'tipo' => 'general',
            'estado' => 'activa',
        ]);

        $this->upsertRecord(Cama::class, [
            'hospital_id' => $site->getKey(),
            'habitacion_id' => $room->getKey(),
            'codigo' => 'CAMA-DEMO',
        ], ['estado' => 'disponible']);

        $specialty = $this->upsertRecord(Especialidad::class, ['codigo' => 'DEMO-GEN'], [
            'nombre' => 'Especialidad clínica de demostración',
            'activa' => true,
        ]);

        $this->upsertRecord(Especialidad::class, ['codigo' => 'DEMO-ENF'], [
            'nombre' => 'Enfermería de demostración',
            'activa' => true,
        ]);
    }
}
