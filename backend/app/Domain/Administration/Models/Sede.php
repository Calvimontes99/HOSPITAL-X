<?php

namespace App\Domain\Administration\Models;

use App\Domain\Admissions\Models\Cita;
use App\Domain\Admissions\Models\ColaAtencion;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Admissions\Models\PantallaDigital;
use App\Domain\Admissions\Models\Turno;
use App\Domain\Audit\Models\AccesoHistorialLog;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Domain\Audit\Models\Notificacion;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Clinical\Models\RegistroEnfermeria;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Emergency\Models\Hospitalizacion;
use App\Domain\Finance\Models\Caja;
use App\Domain\Finance\Models\Convenio;
use App\Domain\Finance\Models\Factura;
use App\Domain\PatientRegistry\Models\PacienteAlerta;
use App\Domain\Pharmacy\Models\Compra;
use App\Domain\Pharmacy\Models\Dispensacion;
use App\Domain\Pharmacy\Models\LoteMedicamento;
use App\Domain\Pharmacy\Models\MovimientoInventario;
use App\Domain\Pharmacy\Models\Receta;
use App\Domain\Shared\Models\DomainModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sede extends DomainModel
{
    protected $table = 'sedes';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function departamentos(): HasMany
    {
        return $this->hasMany(Departamento::class, 'hospital_id');
    }

    public function servicios(): HasMany
    {
        return $this->hasMany(ServicioHospitalario::class, 'hospital_id');
    }

    public function consultorios(): HasMany
    {
        return $this->hasMany(Consultorio::class, 'hospital_id');
    }

    public function habitaciones(): HasMany
    {
        return $this->hasMany(Habitacion::class, 'hospital_id');
    }

    public function camas(): HasMany
    {
        return $this->hasMany(Cama::class, 'hospital_id');
    }

    public function personal(): HasMany
    {
        return $this->hasMany(PersonalHospitalario::class, 'hospital_id');
    }

    public function medicos(): HasMany
    {
        return $this->hasMany(Medico::class, 'hospital_id');
    }

    public function enfermeros(): HasMany
    {
        return $this->hasMany(Enfermero::class, 'hospital_id');
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'usuario_sedes', 'hospital_id', 'user_id')
            ->using(UsuarioSede::class)
            ->withPivot(['es_principal', 'estado', 'asignado_en'])
            ->withTimestamps();
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'hospital_id');
    }

    public function episodios(): HasMany
    {
        return $this->hasMany(EpisodioClinico::class, 'hospital_id');
    }

    public function colas(): HasMany
    {
        return $this->hasMany(ColaAtencion::class, 'hospital_id');
    }

    public function pantallas(): HasMany
    {
        return $this->hasMany(PantallaDigital::class, 'hospital_id');
    }

    public function consultas(): HasMany
    {
        return $this->hasMany(ConsultaMedica::class, 'hospital_id');
    }

    public function registrosEnfermeria(): HasMany
    {
        return $this->hasMany(RegistroEnfermeria::class, 'hospital_id');
    }

    public function ordenesMedicas(): HasMany
    {
        return $this->hasMany(OrdenMedica::class, 'hospital_id');
    }

    public function hospitalizaciones(): HasMany
    {
        return $this->hasMany(Hospitalizacion::class, 'hospital_id');
    }

    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class, 'hospital_id');
    }

    public function convenios(): HasMany
    {
        return $this->hasMany(Convenio::class, 'hospital_id');
    }

    public function cajas(): HasMany
    {
        return $this->hasMany(Caja::class, 'hospital_id');
    }

    public function compras(): HasMany
    {
        return $this->hasMany(Compra::class, 'hospital_id');
    }

    public function lotesMedicamentos(): HasMany
    {
        return $this->hasMany(LoteMedicamento::class, 'hospital_id');
    }

    public function movimientosInventario(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'hospital_id');
    }

    public function turnos(): HasMany
    {
        return $this->hasMany(Turno::class, 'hospital_id');
    }

    public function recetas(): HasMany
    {
        return $this->hasMany(Receta::class, 'hospital_id');
    }

    public function dispensaciones(): HasMany
    {
        return $this->hasMany(Dispensacion::class, 'hospital_id');
    }

    public function alertasPacientes(): HasMany
    {
        return $this->hasMany(PacienteAlerta::class, 'hospital_id');
    }

    public function auditoria(): HasMany
    {
        return $this->hasMany(AuditoriaOperacion::class, 'hospital_id');
    }

    public function accesosHistoriaClinica(): HasMany
    {
        return $this->hasMany(AccesoHistorialLog::class, 'hospital_id');
    }

    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class, 'hospital_id');
    }
}
