<?php

namespace App\Domain\Pharmacy\Models;

use App\Domain\Administration\Models\Enfermero;
use App\Domain\Clinical\Models\RegistroEnfermeria;
use App\Domain\Pharmacy\Enums\AdministracionMedicamentoEstado;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdministracionMedicamento extends HospitalModel
{
    protected $table = 'administraciones_medicamentos';

    protected $hidden = ['observaciones', 'motivo_omision'];

    protected function casts(): array
    {
        return [
            'estado' => AdministracionMedicamentoEstado::class,
            'dosis_administrada' => 'decimal:4',
            'administrado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function registroEnfermeria(): BelongsTo
    {
        return $this->belongsTo(RegistroEnfermeria::class, 'registro_enfermeria_id');
    }

    public function receta(): BelongsTo
    {
        return $this->belongsTo(Receta::class, 'receta_id');
    }

    public function recetaItem(): BelongsTo
    {
        return $this->belongsTo(RecetaItem::class, 'receta_item_id');
    }

    public function enfermero(): BelongsTo
    {
        return $this->belongsTo(Enfermero::class, 'administrado_por_enfermero_id');
    }
}
