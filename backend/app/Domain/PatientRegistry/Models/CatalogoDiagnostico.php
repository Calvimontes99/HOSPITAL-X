<?php

namespace App\Domain\PatientRegistry\Models;

use App\Domain\Clinical\Models\Diagnostico;
use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogoDiagnostico extends DomainModel
{
    protected $table = 'catalogo_diagnosticos';

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'diagnostico_padre_id');
    }

    public function hijos(): HasMany
    {
        return $this->hasMany(self::class, 'diagnostico_padre_id');
    }

    public function diagnosticos(): HasMany
    {
        return $this->hasMany(Diagnostico::class, 'catalogo_diagnostico_id');
    }

    public function enfermedadesCronicas(): HasMany
    {
        return $this->hasMany(EnfermedadCronica::class, 'diagnostico_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('activo', true);
    }
}
