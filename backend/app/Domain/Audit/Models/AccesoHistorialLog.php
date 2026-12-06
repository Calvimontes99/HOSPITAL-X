<?php

namespace App\Domain\Audit\Models;

use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccesoHistorialLog extends HospitalModel
{
    protected $table = 'accesos_historial_logs';

    protected $hidden = ['ip_address'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['accedido_en' => 'immutable_datetime'];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
