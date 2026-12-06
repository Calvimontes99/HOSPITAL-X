<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Administration\Models\Enfermero;
use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Models\User;

class ClinicalStaffResolver
{
    public function nurse(int $hospitalId, User $actor): Enfermero
    {
        $nurse = Enfermero::query()
            ->forHospital($hospitalId)
            ->whereHas('personal', fn ($query) => $query
                ->where('user_id', $actor->getKey())
                ->where('estado', 'activo'))
            ->first();

        if ($nurse === null) {
            throw new ClinicalWorkflowException(
                'active_nurse_profile_required',
                'La cuenta autorizada debe estar vinculada a un perfil activo de enfermería en esta sede.',
            );
        }

        return $nurse;
    }

    public function doctor(int $hospitalId, User $actor): Medico
    {
        $doctor = Medico::query()
            ->forHospital($hospitalId)
            ->whereHas('personal', fn ($query) => $query
                ->where('user_id', $actor->getKey())
                ->where('estado', 'activo'))
            ->first();

        if ($doctor === null) {
            throw new ClinicalWorkflowException(
                'active_doctor_profile_required',
                'La cuenta autorizada debe estar vinculada a un perfil médico activo en esta sede.',
            );
        }

        return $doctor;
    }

    public function activePersonnel(int $hospitalId, int $personnelId): PersonalHospitalario
    {
        return PersonalHospitalario::query()
            ->forHospital($hospitalId)
            ->whereKey($personnelId)
            ->where('estado', 'activo')
            ->firstOrFail();
    }

    public function activePersonnelForActor(int $hospitalId, User $actor): PersonalHospitalario
    {
        $personnel = PersonalHospitalario::query()
            ->forHospital($hospitalId)
            ->where('user_id', $actor->getKey())
            ->where('estado', 'activo')
            ->first();

        if ($personnel === null) {
            throw new ClinicalWorkflowException(
                'active_diagnostic_personnel_required',
                'La cuenta debe estar vinculada a personal activo de la sede para operar estudios diagnósticos.',
            );
        }

        return $personnel;
    }
}
