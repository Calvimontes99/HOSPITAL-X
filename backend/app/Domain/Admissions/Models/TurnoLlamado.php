<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Administration\Models\Consultorio;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User as AuthUser;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TurnoLlamado extends HospitalModel
{
    protected $table = 'turnos_llamados';

    protected function casts(): array
    {
        return [
            'secuencia' => 'integer',
            'llamado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class, 'turno_id');
    }

    public function pantalla(): BelongsTo
    {
        return $this->belongsTo(PantallaDigital::class, 'pantalla_digital_id');
    }

    public function consultorio(): BelongsTo
    {
        return $this->belongsTo(Consultorio::class, 'consultorio_id');
    }

    public function llamadoPor(): BelongsTo
    {
        return $this->belongsTo(AuthUser::class, 'llamado_por_user_id');
    }
}
