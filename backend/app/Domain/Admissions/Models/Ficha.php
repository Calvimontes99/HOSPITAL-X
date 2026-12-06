<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Admissions\Enums\FichaEstado;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ficha extends HospitalModel
{
    protected $table = 'fichas';

    protected function casts(): array
    {
        return [
            'estado' => FichaEstado::class,
            'fecha_emision' => 'immutable_date',
            'numero' => 'integer',
            'emitida_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function turnos(): HasMany
    {
        return $this->hasMany(Turno::class, 'ficha_id');
    }
}
