<?php

namespace App\Domain\Diagnostics\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Diagnostics\Enums\ResultadoImagenEstado;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResultadoImagen extends HospitalModel
{
    protected $table = 'resultados_imagen';

    protected $hidden = ['hallazgos', 'impresion_diagnostica'];

    protected function casts(): array
    {
        return [
            'estado' => ResultadoImagenEstado::class,
            'version' => 'integer',
            'informado_en' => 'immutable_datetime',
            'firmado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function ordenImagen(): BelongsTo
    {
        return $this->belongsTo(OrdenImagen::class, 'orden_imagen_id');
    }

    public function radiologo(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'radiologo_medico_id');
    }

    public function redactadoPor(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'redactado_por_personal_id');
    }

    public function firmadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'firmado_por_user_id');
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
        return $this->hasMany(ArchivoMedico::class, 'resultado_imagen_id');
    }
}
