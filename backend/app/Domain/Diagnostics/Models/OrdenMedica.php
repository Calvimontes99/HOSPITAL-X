<?php

namespace App\Domain\Diagnostics\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Diagnostics\Enums\OrdenMedicaEstado;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrdenMedica extends HospitalModel
{
    protected $table = 'ordenes_medicas';

    protected $hidden = ['indicaciones'];

    protected function casts(): array
    {
        return [
            'estado' => OrdenMedicaEstado::class,
            'ordenada_en' => 'immutable_datetime',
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

    public function medicoOrdenante(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'medico_ordenante_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrdenMedicaItem::class, 'orden_medica_id');
    }
}
