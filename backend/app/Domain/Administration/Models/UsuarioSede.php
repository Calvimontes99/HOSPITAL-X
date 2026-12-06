<?php

namespace App\Domain\Administration\Models;

use App\Domain\Shared\Models\DomainPivot;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsuarioSede extends DomainPivot
{
    protected $table = 'usuario_sedes';

    protected function casts(): array
    {
        return [
            'es_principal' => 'boolean',
            'asignado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'hospital_id');
    }
}
