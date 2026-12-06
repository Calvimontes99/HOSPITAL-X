<?php

namespace App\Domain\Diagnostics\Models;

use App\Domain\Diagnostics\Enums\ResultadoLaboratorioEstado;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResultadoLaboratorio extends HospitalModel
{
    protected $table = 'resultados_laboratorio';

    protected $hidden = ['valor_numerico', 'valor_textual', 'referencia', 'comentario'];

    protected function casts(): array
    {
        return [
            'valor_numerico' => 'decimal:6',
            'estado' => ResultadoLaboratorioEstado::class,
            'version' => 'integer',
            'verificado_en' => 'immutable_datetime',
            'resultado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function ordenLaboratorio(): BelongsTo
    {
        return $this->belongsTo(OrdenLaboratorio::class, 'orden_laboratorio_id');
    }

    public function muestra(): BelongsTo
    {
        return $this->belongsTo(MuestraLaboratorio::class, 'muestra_id');
    }

    public function verificadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verificado_por_user_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }

    public function enmiendaDe(): BelongsTo
    {
        return $this->belongsTo(self::class, 'enmienda_de_id');
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(self::class, 'enmienda_de_id');
    }

    public function archivos(): HasMany
    {
        return $this->hasMany(ArchivoMedico::class, 'resultado_laboratorio_id');
    }
}
