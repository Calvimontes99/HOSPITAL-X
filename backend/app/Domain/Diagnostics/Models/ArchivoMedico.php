<?php

namespace App\Domain\Diagnostics\Models;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchivoMedico extends HospitalModel
{
    protected $table = 'archivos_medicos';

    protected $hidden = ['disco', 'ruta', 'sha256'];

    protected function casts(): array
    {
        return [
            'tamano_bytes' => 'integer',
            'cifrado' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function cargadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cargado_por_user_id');
    }

    public function itemOrden(): BelongsTo
    {
        return $this->belongsTo(OrdenMedicaItem::class, 'orden_medica_item_id');
    }

    public function resultadoLaboratorio(): BelongsTo
    {
        return $this->belongsTo(ResultadoLaboratorio::class, 'resultado_laboratorio_id');
    }

    public function resultadoImagen(): BelongsTo
    {
        return $this->belongsTo(ResultadoImagen::class, 'resultado_imagen_id');
    }
}
