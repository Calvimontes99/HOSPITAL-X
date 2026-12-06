<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Domain\Administration\Models\Permiso;
use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Administration\Models\Rol;
use App\Domain\Administration\Models\Sede;
use App\Domain\Administration\Models\UsuarioSede;
use App\Domain\Audit\Models\NotificacionUsuario;
use App\Domain\PatientRegistry\Models\Paciente;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function sedes(): BelongsToMany
    {
        return $this->belongsToMany(Sede::class, 'usuario_sedes', 'user_id', 'hospital_id')
            ->using(UsuarioSede::class)
            ->withPivot(['es_principal', 'estado', 'asignado_en'])
            ->withTimestamps();
    }

    public function membresiasSede(): HasMany
    {
        return $this->hasMany(UsuarioSede::class, 'user_id');
    }

    public function personalHospitalario(): HasMany
    {
        return $this->hasMany(PersonalHospitalario::class, 'user_id');
    }

    public function perfilPaciente(): HasOne
    {
        return $this->hasOne(Paciente::class, 'user_id');
    }

    public function rolesHospitalarios(): BelongsToMany
    {
        return $this->morphToMany(Rol::class, 'model', 'model_has_roles', 'model_id', 'role_id')
            ->withPivot('hospital_id');
    }

    public function permisosHospitalarios(): BelongsToMany
    {
        return $this->morphToMany(Permiso::class, 'model', 'model_has_permissions', 'model_id', 'permission_id')
            ->withPivot('hospital_id');
    }

    public function notificacionesRecibidas(): HasMany
    {
        return $this->hasMany(NotificacionUsuario::class, 'user_id');
    }
}
