<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EstadoAtencion extends DomainModel
{
    protected $table = 'estados_atencion';

    protected function casts(): array
    {
        return [
            'terminal' => 'boolean',
            'orden' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function turnos(): HasMany
    {
        return $this->hasMany(Turno::class, 'estado_atencion_id');
    }
}
