<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tratamiento extends HospitalModel
{
    protected $table = 'tratamientos';

    protected function casts(): array
    {
        return [
            'inicia_en' => 'immutable_datetime',
            'termina_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function consulta(): BelongsTo
    {
        return $this->belongsTo(ConsultaMedica::class, 'consulta_medica_id');
    }

    public function diagnostico(): BelongsTo
    {
        return $this->belongsTo(Diagnostico::class, 'diagnostico_id');
    }

    public function indicadoPor(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'indicado_por_medico_id');
    }
}
