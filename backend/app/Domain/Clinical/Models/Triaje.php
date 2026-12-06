<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Administration\Models\Enfermero;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Enums\TriajeEstado;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Triaje extends HospitalModel
{
    protected $table = 'triajes';

    protected function casts(): array
    {
        return [
            'estado' => TriajeEstado::class,
            'nivel_prioridad' => 'integer',
            'evaluado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function protocolo(): BelongsTo
    {
        return $this->belongsTo(ProtocoloTriaje::class, 'protocolo_triaje_id');
    }

    public function enfermero(): BelongsTo
    {
        return $this->belongsTo(Enfermero::class, 'enfermero_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }

    public function signosVitales(): HasMany
    {
        return $this->hasMany(SignoVital::class, 'triaje_id');
    }
}
