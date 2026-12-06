<?php

namespace App\Domain\Finance\Models;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Finance\Enums\FacturaEstado;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Factura extends HospitalModel
{
    protected $table = 'facturas';

    protected function casts(): array
    {
        return [
            'estado' => FacturaEstado::class,
            'subtotal' => 'decimal:2',
            'descuento_total' => 'decimal:2',
            'impuesto_total' => 'decimal:2',
            'total' => 'decimal:2',
            'emitida_en' => 'immutable_datetime',
            'anulada_en' => 'immutable_datetime',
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

    public function convenio(): BelongsTo
    {
        return $this->belongsTo(Convenio::class, 'convenio_id');
    }

    public function emitidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emitida_por_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FacturaItem::class, 'factura_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'factura_id');
    }

    public function scopeIssued(Builder $query): Builder
    {
        return $query->whereIn('estado', [
            FacturaEstado::Emitida->value,
            FacturaEstado::ParcialmentePagada->value,
            FacturaEstado::Pagada->value,
        ]);
    }
}
