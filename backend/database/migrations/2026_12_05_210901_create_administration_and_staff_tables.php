<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sedes', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nombre');
            $table->string('zona_horaria', 64)->default('America/La_Paz');
            $table->enum('estado', ['activa', 'inactiva'])->default('activa');
            $table->timestampsTz();
        });

        Schema::create('departamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->string('codigo', 30);
            $table->string('nombre');
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo']);
            $table->unique(['id', 'hospital_id'], 'departamentos_id_hospital_unique');
        });

        Schema::create('servicios_hospitalarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('departamento_id');
            $table->string('codigo', 30);
            $table->string('nombre');
            $table->enum('tipo', ['clinico', 'diagnostico', 'farmacia', 'emergencia', 'administrativo', 'otro']);
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo']);
            $table->unique(['id', 'hospital_id'], 'servicios_id_hospital_unique');
            $table->foreign(['departamento_id', 'hospital_id'], 'servicios_departamento_hospital_fk')
                ->references(['id', 'hospital_id'])->on('departamentos')->restrictOnDelete();
            $table->index(['hospital_id', 'departamento_id', 'estado']);
        });

        Schema::create('consultorios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('departamento_id')->nullable();
            $table->foreignId('servicio_hospitalario_id')->nullable();
            $table->string('codigo', 30);
            $table->string('nombre');
            $table->enum('estado', ['activo', 'inactivo', 'mantenimiento'])->default('activo');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo']);
            $table->unique(['id', 'hospital_id'], 'consultorios_id_hospital_unique');
            $table->foreign(['departamento_id', 'hospital_id'], 'consultorios_departamento_hospital_fk')
                ->references(['id', 'hospital_id'])->on('departamentos')->restrictOnDelete();
            $table->foreign(['servicio_hospitalario_id', 'hospital_id'], 'consultorios_servicio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
        });

        Schema::create('habitaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('departamento_id');
            $table->string('codigo', 30);
            $table->string('nombre')->nullable();
            $table->enum('tipo', ['general', 'aislamiento', 'uci', 'emergencia', 'otro'])->default('general');
            $table->enum('estado', ['activa', 'inactiva', 'mantenimiento'])->default('activa');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo']);
            $table->unique(['id', 'hospital_id'], 'habitaciones_id_hospital_unique');
            $table->foreign(['departamento_id', 'hospital_id'], 'habitaciones_departamento_hospital_fk')
                ->references(['id', 'hospital_id'])->on('departamentos')->restrictOnDelete();
        });

        Schema::create('camas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('habitacion_id');
            $table->string('codigo', 30);
            $table->enum('estado', ['disponible', 'bloqueada', 'mantenimiento'])->default('disponible');
            $table->timestampsTz();
            $table->unique(['habitacion_id', 'codigo']);
            $table->unique(['id', 'hospital_id'], 'camas_id_hospital_unique');
            $table->foreign(['habitacion_id', 'hospital_id'], 'camas_habitacion_hospital_fk')
                ->references(['id', 'hospital_id'])->on('habitaciones')->restrictOnDelete();
            $table->index(['hospital_id', 'estado']);
        });

        Schema::create('usuario_sedes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->boolean('es_principal')->default(false);
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->timestampTz('asignado_en')->useCurrent();
            $table->timestampsTz();
            $table->unique(['user_id', 'hospital_id']);
            $table->index(['hospital_id', 'estado', 'user_id']);
        });
        \Illuminate\Support\Facades\DB::statement(
            'CREATE UNIQUE INDEX usuario_sedes_principal_unique ON usuario_sedes (user_id) WHERE es_principal AND estado = \'activo\''
        );

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->string('name');
            $table->string('guard_name');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'name', 'guard_name']);
            $table->unique(['id', 'hospital_id'], 'roles_id_hospital_unique');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestampsTz();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->foreignId('role_id');
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type', 'hospital_id'], 'model_has_roles_primary');
            $table->foreign(['role_id', 'hospital_id'], 'model_has_roles_role_hospital_fk')
                ->references(['id', 'hospital_id'])->on('roles')->cascadeOnDelete();
            $table->index(['model_id', 'model_type', 'hospital_id'], 'model_has_roles_model_index');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type', 'hospital_id'], 'model_has_permissions_primary');
            $table->index(['model_id', 'model_type', 'hospital_id'], 'model_has_permissions_model_index');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('personal_hospitalario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('departamento_id')->nullable();
            $table->string('codigo_empleado', 40);
            $table->string('nombres');
            $table->string('apellidos');
            $table->string('segundo_apellido')->nullable();
            $table->string('titulo_cargo')->nullable();
            $table->string('telefono', 40)->nullable();
            $table->string('correo')->nullable();
            $table->date('fecha_contratacion')->nullable();
            $table->date('fecha_baja')->nullable();
            $table->enum('estado', ['activo', 'inactivo', 'licencia'])->default('activo');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo_empleado']);
            $table->unique(['id', 'hospital_id'], 'personal_hospitalario_id_hospital_unique');
            $table->foreign(['departamento_id', 'hospital_id'], 'personal_departamento_hospital_fk')
                ->references(['id', 'hospital_id'])->on('departamentos')->restrictOnDelete();
            $table->index(['hospital_id', 'departamento_id', 'estado']);
        });
        \Illuminate\Support\Facades\DB::statement(
            'CREATE UNIQUE INDEX personal_hospitalario_user_hospital_unique ON personal_hospitalario (user_id, hospital_id) WHERE user_id IS NOT NULL'
        );

        Schema::create('medicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('personal_hospitalario_id');
            $table->string('matricula_profesional', 80);
            $table->string('entidad_emisora_matricula', 120)->nullable();
            $table->enum('estado', ['activo', 'inactivo', 'suspendido'])->default('activo');
            $table->timestampsTz();
            $table->unique(['personal_hospitalario_id', 'hospital_id']);
            $table->unique(['hospital_id', 'matricula_profesional']);
            $table->unique(['id', 'hospital_id'], 'medicos_id_hospital_unique');
            $table->foreign(['personal_hospitalario_id', 'hospital_id'], 'medicos_personal_hospital_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
        });

        Schema::create('enfermeros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('personal_hospitalario_id');
            $table->string('matricula_profesional', 80);
            $table->string('entidad_emisora_matricula', 120)->nullable();
            $table->enum('estado', ['activo', 'inactivo', 'suspendido'])->default('activo');
            $table->timestampsTz();
            $table->unique(['personal_hospitalario_id', 'hospital_id']);
            $table->unique(['hospital_id', 'matricula_profesional']);
            $table->unique(['id', 'hospital_id'], 'enfermeros_id_hospital_unique');
            $table->foreign(['personal_hospitalario_id', 'hospital_id'], 'enfermeros_personal_hospital_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
        });

        Schema::create('especialidades', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->string('nombre');
            $table->boolean('activa')->default(true);
            $table->timestampsTz();
        });

        Schema::create('medico_especialidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('medico_id');
            $table->foreignId('especialidad_id')->constrained('especialidades')->restrictOnDelete();
            $table->boolean('es_principal')->default(false);
            $table->date('vigente_desde')->nullable();
            $table->date('vigente_hasta')->nullable();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'medico_id', 'especialidad_id']);
            $table->foreign(['medico_id', 'hospital_id'], 'medico_especialidad_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->index(['hospital_id', 'especialidad_id', 'medico_id']);
        });
        \Illuminate\Support\Facades\DB::statement(
            'CREATE UNIQUE INDEX medico_especialidades_principal_unique ON medico_especialidades (hospital_id, medico_id) WHERE es_principal'
        );

        Schema::create('asignaciones_consultorio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('medico_id');
            $table->foreignId('consultorio_id');
            $table->timestampTz('inicia_en');
            $table->timestampTz('termina_en')->nullable();
            $table->enum('estado', ['activa', 'cancelada', 'finalizada'])->default('activa');
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'asignaciones_consultorio_id_hospital_unique');
            $table->foreign(['medico_id', 'hospital_id'], 'asignaciones_consultorio_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->foreign(['consultorio_id', 'hospital_id'], 'asignaciones_consultorio_sala_hospital_fk')
                ->references(['id', 'hospital_id'])->on('consultorios')->restrictOnDelete();
            $table->index(['hospital_id', 'medico_id', 'inicia_en']);
        });
        \Illuminate\Support\Facades\DB::statement(
            'ALTER TABLE asignaciones_consultorio ADD CONSTRAINT asignaciones_consultorio_rango_check CHECK (termina_en IS NULL OR termina_en > inicia_en)'
        );

        Schema::create('horarios_atencion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('medico_id');
            $table->foreignId('especialidad_id')->constrained('especialidades')->restrictOnDelete();
            $table->foreignId('servicio_hospitalario_id');
            $table->foreignId('asignacion_consultorio_id')->nullable();
            $table->unsignedSmallInteger('dia_semana');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->unsignedSmallInteger('duracion_turno_minutos');
            $table->unsignedSmallInteger('capacidad');
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'horarios_atencion_id_hospital_unique');
            $table->foreign(['medico_id', 'hospital_id'], 'horarios_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->foreign(['servicio_hospitalario_id', 'hospital_id'], 'horarios_servicio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
            $table->foreign(['asignacion_consultorio_id', 'hospital_id'], 'horarios_consultorio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('asignaciones_consultorio')->restrictOnDelete();
            $table->index(['hospital_id', 'medico_id', 'dia_semana', 'estado']);
            $table->index(['hospital_id', 'servicio_hospitalario_id', 'vigente_desde', 'vigente_hasta']);
        });
        \Illuminate\Support\Facades\DB::statement(
            'ALTER TABLE horarios_atencion ADD CONSTRAINT horarios_atencion_rangos_check CHECK (dia_semana BETWEEN 0 AND 6 AND hora_fin > hora_inicio AND duracion_turno_minutos > 0 AND capacidad > 0 AND (vigente_hasta IS NULL OR vigente_hasta >= vigente_desde))'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('horarios_atencion');
        Schema::dropIfExists('asignaciones_consultorio');
        Schema::dropIfExists('medico_especialidades');
        Schema::dropIfExists('especialidades');
        Schema::dropIfExists('enfermeros');
        Schema::dropIfExists('medicos');
        Schema::dropIfExists('personal_hospitalario');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('usuario_sedes');
        Schema::dropIfExists('camas');
        Schema::dropIfExists('habitaciones');
        Schema::dropIfExists('consultorios');
        Schema::dropIfExists('servicios_hospitalarios');
        Schema::dropIfExists('departamentos');
        Schema::dropIfExists('sedes');
    }
};
