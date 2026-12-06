<?php

namespace App\Domain\Emergency\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AltaHospitalaria extends HospitalModel
{
    protected $table = 'altas_hospitalarias';

    protected function casts(): array
    {
        return [
            'alta_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function hospitalizacion(): BelongsTo
    {
        return $this->belongsTo(Hospitalizacion::class, 'hospitalizacion_id');
    }

    public function responsableMedico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'responsable_medico_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }
}
