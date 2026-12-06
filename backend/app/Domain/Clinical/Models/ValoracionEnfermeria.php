<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ValoracionEnfermeria extends HospitalModel
{
    protected $table = 'valoraciones_enfermeria';

    public function registro(): BelongsTo
    {
        return $this->belongsTo(RegistroEnfermeria::class, 'registro_enfermeria_id');
    }

    public function signosVitales(): HasMany
    {
        return $this->hasMany(SignoVital::class, 'valoracion_enfermeria_id');
    }
}
