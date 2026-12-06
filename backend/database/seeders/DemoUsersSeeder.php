<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\AsignacionConsultorio;
use App\Domain\Administration\Models\Consultorio;
use App\Domain\Administration\Models\Departamento;
use App\Domain\Administration\Models\Enfermero;
use App\Domain\Administration\Models\Especialidad;
use App\Domain\Administration\Models\HorarioAtencion;
use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\MedicoEspecialidad;
use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Administration\Models\Rol;
use App\Domain\Administration\Models\Sede;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoUsersSeeder extends DemoSeeder
{
    public function run(): void
    {
        $this->ensureNotProduction();

        $password = $this->demoPassword();

        $site = Sede::query()->where('codigo', 'HX-DEMO')->firstOrFail();

        $definitions = [
            'admin' => ['name' => 'Administración Demo', 'email' => 'demo.admin@hospital-x.example.test', 'role' => 'administrador'],
            'doctor' => ['name' => 'Médico Demo', 'email' => 'demo.medico@hospital-x.example.test', 'role' => 'medico'],
            'nurse' => ['name' => 'Enfermería Demo', 'email' => 'demo.enfermeria@hospital-x.example.test', 'role' => 'enfermeria'],
            'admission' => ['name' => 'Admisión Demo', 'email' => 'demo.admision@hospital-x.example.test', 'role' => 'admision'],
            'lab' => ['name' => 'Laboratorio Demo', 'email' => 'demo.laboratorio@hospital-x.example.test', 'role' => 'laboratorio'],
            'pharmacy' => ['name' => 'Farmacia Demo', 'email' => 'demo.farmacia@hospital-x.example.test', 'role' => 'farmacia'],
            'cashier' => ['name' => 'Caja Demo', 'email' => 'demo.caja@hospital-x.example.test', 'role' => 'caja'],
            'patient' => ['name' => 'Paciente Portal Demo', 'email' => 'demo.paciente@hospital-x.example.test', 'role' => 'paciente'],
        ];

        $users = [];
        foreach ($definitions as $key => $definition) {
            $user = User::query()->where('email', $definition['email'])->first() ?? new User;
            $user->forceFill([
                'name' => $definition['name'],
                'email' => $definition['email'],
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ])->save();
            $users[$key] = $user;

            DB::table('usuario_sedes')->updateOrInsert([
                'user_id' => $user->getKey(),
                'hospital_id' => $site->getKey(),
            ], [
                'es_principal' => true,
                'estado' => 'activo',
                'asignado_en' => now(),
                'updated_at' => now(),
                'created_at' => $user->created_at ?? now(),
            ]);

            $role = Rol::query()->where('hospital_id', $site->getKey())
                ->where('name', $definition['role'])->where('guard_name', 'web')->firstOrFail();

            DB::table('model_has_roles')->updateOrInsert([
                'role_id' => $role->getKey(),
                'hospital_id' => $site->getKey(),
                'model_type' => $user->getMorphClass(),
                'model_id' => $user->getKey(),
            ], []);
        }

        $staffDefinitions = [
            ['key' => 'admin', 'code' => 'DEMO-EMP-001', 'first' => 'Administración', 'last' => 'Demo', 'title' => 'Administración', 'department' => 'ADMIN'],
            ['key' => 'doctor', 'code' => 'DEMO-EMP-002', 'first' => 'Médico', 'last' => 'Demo', 'title' => 'Médico de demostración', 'department' => 'CLIN'],
            ['key' => 'nurse', 'code' => 'DEMO-EMP-003', 'first' => 'Enfermería', 'last' => 'Demo', 'title' => 'Enfermería de demostración', 'department' => 'CLIN'],
            ['key' => 'admission', 'code' => 'DEMO-EMP-004', 'first' => 'Admisión', 'last' => 'Demo', 'title' => 'Admisión', 'department' => 'ADMIN'],
            ['key' => 'lab', 'code' => 'DEMO-EMP-005', 'first' => 'Laboratorio', 'last' => 'Demo', 'title' => 'Técnico de laboratorio', 'department' => 'DIAG'],
            ['key' => 'pharmacy', 'code' => 'DEMO-EMP-006', 'first' => 'Farmacia', 'last' => 'Demo', 'title' => 'Farmacia', 'department' => 'FARM'],
            ['key' => 'cashier', 'code' => 'DEMO-EMP-007', 'first' => 'Caja', 'last' => 'Demo', 'title' => 'Caja', 'department' => 'ADMIN'],
        ];

        $staff = [];
        foreach ($staffDefinitions as $definition) {
            $department = Departamento::query()->where('hospital_id', $site->getKey())
                ->where('codigo', $definition['department'])->firstOrFail();

            $staff[$definition['key']] = $this->upsertRecord(PersonalHospitalario::class, [
                'hospital_id' => $site->getKey(),
                'codigo_empleado' => $definition['code'],
            ], [
                'user_id' => $users[$definition['key']]->getKey(),
                'departamento_id' => $department->getKey(),
                'nombres' => $definition['first'],
                'apellidos' => $definition['last'],
                'titulo_cargo' => $definition['title'],
                'correo' => $definitions[$definition['key']]['email'],
                'fecha_contratacion' => now()->toDateString(),
                'estado' => 'activo',
            ]);
        }

        $doctor = $this->upsertRecord(Medico::class, [
            'hospital_id' => $site->getKey(),
            'personal_hospitalario_id' => $staff['doctor']->getKey(),
        ], [
            'matricula_profesional' => 'DEMO-MED-001',
            'entidad_emisora_matricula' => 'Registro ficticio de demostración',
            'estado' => 'activo',
        ]);

        $this->upsertRecord(Enfermero::class, [
            'hospital_id' => $site->getKey(),
            'personal_hospitalario_id' => $staff['nurse']->getKey(),
        ], [
            'matricula_profesional' => 'DEMO-ENF-001',
            'entidad_emisora_matricula' => 'Registro ficticio de demostración',
            'estado' => 'activo',
        ]);

        $specialty = Especialidad::query()->where('codigo', 'DEMO-GEN')->firstOrFail();
        $this->upsertRecord(MedicoEspecialidad::class, [
            'hospital_id' => $site->getKey(),
            'medico_id' => $doctor->getKey(),
            'especialidad_id' => $specialty->getKey(),
        ], [
            'es_principal' => true,
            'vigente_desde' => now()->toDateString(),
        ]);

        $office = Consultorio::query()->where('hospital_id', $site->getKey())->where('codigo', 'CONS-DEMO')->firstOrFail();
        $service = ServicioHospitalario::query()->where('hospital_id', $site->getKey())->where('codigo', 'CONSULTA')->firstOrFail();
        $assignment = $this->upsertRecord(AsignacionConsultorio::class, [
            'hospital_id' => $site->getKey(),
            'medico_id' => $doctor->getKey(),
            'consultorio_id' => $office->getKey(),
            'estado' => 'activa',
        ], ['inicia_en' => now()->startOfDay()]);

        $this->upsertRecord(HorarioAtencion::class, [
            'hospital_id' => $site->getKey(),
            'medico_id' => $doctor->getKey(),
            'especialidad_id' => $specialty->getKey(),
            'servicio_hospitalario_id' => $service->getKey(),
            'dia_semana' => now()->dayOfWeek,
            'vigente_desde' => now()->toDateString(),
        ], [
            'asignacion_consultorio_id' => $assignment->getKey(),
            'hora_inicio' => '08:00',
            'hora_fin' => '17:00',
            'duracion_turno_minutos' => 30,
            'capacidad' => 20,
            'estado' => 'activo',
        ]);

    }
}
