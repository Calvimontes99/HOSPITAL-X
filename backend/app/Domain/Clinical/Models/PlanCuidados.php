<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Administration\Models\Enfermero;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanCuidados extends HospitalModel
{
    protected $table = 'planes_cuidados';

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

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Enfermero::class, 'responsable_enfermero_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PlanCuidadosItem::class, 'plan_cuidados_id');
    }
}
