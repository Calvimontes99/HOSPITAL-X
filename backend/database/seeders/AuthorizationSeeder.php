<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\Permiso;
use App\Domain\Administration\Models\Rol;
use App\Domain\Administration\Models\Sede;
use Illuminate\Support\Facades\DB;

class AuthorizationSeeder extends DemoSeeder
{
    public function run(): void
    {
        $this->ensureNotProduction();

        $site = Sede::query()->where('codigo', 'HX-DEMO')->firstOrFail();
        $permissions = [];

        foreach ([
            'patients.view',
            'patients.create',
            'patients.update',
            'patients.identity.temporary',
            'patients.identity.link_emergency',
            'patients.identity.resolve',
            'patients.identity.verify',
            'patients.identity.review',
            'appointments.manage',
            'admissions.manage',
            'turns.manage',
            'turns.priority.manage',
            'turns.display',
            'clinical.read',
            'clinical.write',
            'triage.read',
            'triage.manage',
            'triage.protocol.manage',
            'nursing.read',
            'nursing.manage',
            'emergencies.read',
            'emergencies.manage',
            'clinical.alerts.read',
            'diagnostics.manage',
            'diagnostics.laboratory.manage',
            'diagnostics.laboratory.verify',
            'diagnostics.imaging.manage',
            'diagnostics.imaging.sign',
            'diagnostics.files.manage',
            'diagnostics.files.read',
            'pharmacy.manage',
            'inpatient.manage',
            'billing.manage',
            'users.manage',
            'reports.view',
            'portal.patient',
        ] as $name) {
            $permissions[$name] = $this->upsertRecord(Permiso::class, [
                'name' => $name,
                'guard_name' => 'web',
            ]);
        }

        $rolePermissions = [
            'administrador' => array_keys($permissions),
            'medico' => ['patients.view', 'appointments.manage', 'admissions.manage', 'turns.manage', 'turns.display', 'clinical.read', 'clinical.write', 'triage.read', 'nursing.read', 'emergencies.read', 'emergencies.manage', 'clinical.alerts.read', 'diagnostics.manage', 'diagnostics.files.read', 'inpatient.manage'],
            'enfermeria' => ['patients.view', 'patients.identity.temporary', 'patients.identity.link_emergency', 'turns.manage', 'turns.display', 'clinical.read', 'clinical.write', 'triage.read', 'triage.manage', 'nursing.read', 'nursing.manage', 'emergencies.read', 'emergencies.manage', 'clinical.alerts.read'],
            'admision' => ['patients.view', 'patients.create', 'patients.update', 'patients.identity.temporary', 'patients.identity.link_emergency', 'patients.identity.resolve', 'patients.identity.verify', 'patients.identity.review', 'appointments.manage', 'admissions.manage', 'turns.manage', 'turns.display', 'emergencies.read'],
            'laboratorio' => ['patients.view', 'diagnostics.manage', 'diagnostics.laboratory.manage', 'diagnostics.laboratory.verify', 'diagnostics.files.manage', 'diagnostics.files.read'],
            'imagenologia' => ['patients.view', 'diagnostics.imaging.manage', 'diagnostics.imaging.sign', 'diagnostics.files.manage', 'diagnostics.files.read'],
            'farmacia' => ['patients.view', 'pharmacy.manage'],
            'caja' => ['patients.view', 'billing.manage'],
            'paciente' => ['portal.patient'],
        ];

        foreach ($rolePermissions as $name => $permissionNames) {
            $role = $this->upsertRecord(Rol::class, [
                'hospital_id' => $site->getKey(),
                'name' => $name,
                'guard_name' => 'web',
            ]);

            DB::table('role_has_permissions')->where('role_id', $role->getKey())->delete();
            foreach ($permissionNames as $permissionName) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'role_id' => $role->getKey(),
                    'permission_id' => $permissions[$permissionName]->getKey(),
                ], []);
            }
        }
    }
}
