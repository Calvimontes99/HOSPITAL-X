<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('citas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('medico_id')->nullable();
            $table->foreignId('especialidad_id')->nullable()->constrained('especialidades')->restrictOnDelete();
            $table->foreignId('servicio_hospitalario_id')->nullable();
            $table->foreignId('horario_atencion_id')->nullable();
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('inicia_en');
            $table->timestampTz('termina_en');
            $table->enum('estado', ['programada', 'confirmada', 'registrada', 'completada', 'cancelada', 'ausente'])->default('programada');
            $table->string('motivo', 500)->nullable();
            $table->text('observaciones')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id', 'paciente_id'], 'citas_id_hospital_paciente_unique');
            $table->foreign(['medico_id', 'hospital_id'], 'citas_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->foreign(['servicio_hospitalario_id', 'hospital_id'], 'citas_servicio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
            $table->foreign(['horario_atencion_id', 'hospital_id'], 'citas_horario_hospital_fk')
                ->references(['id', 'hospital_id'])->on('horarios_atencion')->restrictOnDelete();
            $table->index(['hospital_id', 'medico_id', 'inicia_en', 'estado']);
            $table->index(['hospital_id', 'paciente_id', 'inicia_en']);
            $table->index(['hospital_id', 'servicio_hospitalario_id', 'inicia_en', 'estado']);
        });
        DB::statement(
            "ALTER TABLE citas ADD CONSTRAINT citas_recurso_check CHECK ((medico_id IS NOT NULL) OR (especialidad_id IS NOT NULL) OR (servicio_hospitalario_id IS NOT NULL))"
        );
        DB::statement(
            'ALTER TABLE citas ADD CONSTRAINT citas_intervalo_check CHECK (termina_en > inicia_en)'
        );

        Schema::create('episodios_clinicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('cita_id')->nullable();
            $table->foreignId('creado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('codigo_episodio', 50);
            $table->enum('tipo', ['ambulatorio', 'emergencia', 'internacion', 'procedimiento', 'otro']);
            $table->enum('estado', ['abierto', 'completado', 'cancelado'])->default('abierto');
            $table->timestampTz('iniciado_en')->useCurrent();
            $table->timestampTz('cerrado_en')->nullable();
            $table->text('motivo_ingreso')->nullable();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo_episodio']);
            $table->unique(['cita_id', 'hospital_id']);
            $table->unique(['id', 'hospital_id'], 'episodios_id_hospital_unique');
            $table->unique(['id', 'hospital_id', 'paciente_id'], 'episodios_id_hospital_paciente_unique');
            $table->foreign(['cita_id', 'hospital_id', 'paciente_id'], 'episodios_cita_hospital_paciente_fk')
                ->references(['id', 'hospital_id', 'paciente_id'])->on('citas')->restrictOnDelete();
            $table->index(['hospital_id', 'paciente_id', 'iniciado_en']);
            $table->index(['hospital_id', 'estado', 'iniciado_en']);
        });
        DB::statement(
            "ALTER TABLE episodios_clinicos ADD CONSTRAINT episodios_cierre_check CHECK ((estado = 'abierto' AND cerrado_en IS NULL) OR (estado <> 'abierto' AND cerrado_en IS NOT NULL))"
        );

        Schema::create('fichas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id')->unique();
            $table->date('fecha_emision')->useCurrent();
            $table->unsignedInteger('numero');
            $table->enum('estado', ['emitida', 'en_atencion', 'completada', 'cancelada', 'ausente'])->default('emitida');
            $table->timestampTz('emitida_en')->useCurrent();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'fecha_emision', 'numero']);
            $table->unique(['id', 'hospital_id'], 'fichas_id_hospital_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'fichas_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->index(['hospital_id', 'fecha_emision', 'estado']);
        });
        DB::statement('ALTER TABLE fichas ADD CONSTRAINT fichas_numero_check CHECK (numero > 0)');

        Schema::create('colas_atencion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('servicio_hospitalario_id');
            $table->string('codigo', 30);
            $table->string('nombre');
            $table->enum('estado', ['activa', 'inactiva'])->default('activa');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo']);
            $table->unique(['id', 'hospital_id'], 'colas_id_hospital_unique');
            $table->foreign(['servicio_hospitalario_id', 'hospital_id'], 'colas_servicio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
            $table->index(['hospital_id', 'servicio_hospitalario_id', 'estado']);
        });

        Schema::create('estados_atencion', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nombre', 80);
            $table->boolean('terminal')->default(false);
            $table->unsignedSmallInteger('orden');
            $table->timestampsTz();
        });
        DB::table('estados_atencion')->insert([
            ['codigo' => 'waiting', 'nombre' => 'En espera', 'terminal' => false, 'orden' => 1],
            ['codigo' => 'called', 'nombre' => 'Llamado', 'terminal' => false, 'orden' => 2],
            ['codigo' => 'in_service', 'nombre' => 'En atención', 'terminal' => false, 'orden' => 3],
            ['codigo' => 'completed', 'nombre' => 'Completado', 'terminal' => true, 'orden' => 4],
            ['codigo' => 'cancelled', 'nombre' => 'Cancelado', 'terminal' => true, 'orden' => 5],
            ['codigo' => 'no_show', 'nombre' => 'Ausente', 'terminal' => true, 'orden' => 6],
        ]);

        Schema::create('turnos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('ficha_id');
            $table->foreignId('cola_atencion_id');
            $table->foreignId('estado_atencion_id')->constrained('estados_atencion')->restrictOnDelete();
            $table->unsignedSmallInteger('numero_intento')->default(1);
            $table->date('fecha');
            $table->unsignedInteger('numero');
            $table->unsignedSmallInteger('prioridad')->default(0);
            $table->timestampTz('ingresado_en')->useCurrent();
            $table->timestampTz('iniciado_en')->nullable();
            $table->timestampTz('finalizado_en')->nullable();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'ficha_id', 'cola_atencion_id', 'numero_intento'], 'turnos_ficha_cola_intento_unique');
            $table->unique(['hospital_id', 'cola_atencion_id', 'fecha', 'numero'], 'turnos_numero_cola_fecha_unique');
            $table->unique(['id', 'hospital_id'], 'turnos_id_hospital_unique');
            $table->foreign(['ficha_id', 'hospital_id'], 'turnos_ficha_hospital_fk')
                ->references(['id', 'hospital_id'])->on('fichas')->restrictOnDelete();
            $table->foreign(['cola_atencion_id', 'hospital_id'], 'turnos_cola_hospital_fk')
                ->references(['id', 'hospital_id'])->on('colas_atencion')->restrictOnDelete();
            $table->index(['hospital_id', 'cola_atencion_id', 'estado_atencion_id', 'prioridad', 'ingresado_en']);
        });
        DB::statement(
            'ALTER TABLE turnos ADD CONSTRAINT turnos_valores_check CHECK (numero_intento > 0 AND numero > 0)'
        );
        DB::statement(
            'ALTER TABLE turnos ADD CONSTRAINT turnos_fechas_check CHECK (finalizado_en IS NULL OR (iniciado_en IS NOT NULL AND finalizado_en >= iniciado_en))'
        );

        Schema::create('turnos_llamados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('turno_id');
            $table->foreignId('pantalla_digital_id')->nullable();
            $table->foreignId('llamado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('secuencia');
            $table->enum('resultado', ['anunciado', 'sin_respuesta', 'rellamado', 'cancelado'])->default('anunciado');
            $table->timestampTz('llamado_en')->useCurrent();
            $table->timestampsTz();
            $table->unique(['turno_id', 'secuencia']);
            $table->foreign(['turno_id', 'hospital_id'], 'turnos_llamados_turno_hospital_fk')
                ->references(['id', 'hospital_id'])->on('turnos')->restrictOnDelete();
            $table->index(['hospital_id', 'llamado_en']);
        });

        Schema::create('configuraciones_turnos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('cola_atencion_id');
            $table->string('prefijo', 8);
            $table->enum('reinicio', ['diario', 'continuo'])->default('diario');
            $table->unsignedInteger('siguiente_numero')->default(1);
            $table->date('ultima_fecha')->nullable();
            $table->timestampsTz();
            $table->unique(['cola_atencion_id', 'hospital_id']);
            $table->foreign(['cola_atencion_id', 'hospital_id'], 'config_turnos_cola_hospital_fk')
                ->references(['id', 'hospital_id'])->on('colas_atencion')->restrictOnDelete();
        });
        DB::statement(
            'ALTER TABLE configuraciones_turnos ADD CONSTRAINT configuraciones_turnos_numero_check CHECK (siguiente_numero > 0)'
        );

        Schema::create('pantallas_digitales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->string('codigo', 30);
            $table->string('nombre');
            $table->string('ubicacion')->nullable();
            $table->enum('estado', ['activa', 'inactiva'])->default('activa');
            $table->jsonb('configuracion')->nullable();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo']);
            $table->unique(['id', 'hospital_id'], 'pantallas_id_hospital_unique');
        });

        Schema::table('turnos_llamados', function (Blueprint $table) {
            $table->foreign(['pantalla_digital_id', 'hospital_id'], 'turnos_llamados_pantalla_hospital_fk')
                ->references(['id', 'hospital_id'])->on('pantallas_digitales')->restrictOnDelete();
        });

        Schema::create('pantallas_servicios', function (Blueprint $table) {
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('pantalla_digital_id');
            $table->foreignId('cola_atencion_id');
            $table->primary(['pantalla_digital_id', 'cola_atencion_id']);
            $table->foreign(['pantalla_digital_id', 'hospital_id'], 'pantallas_servicios_pantalla_hospital_fk')
                ->references(['id', 'hospital_id'])->on('pantallas_digitales')->cascadeOnDelete();
            $table->foreign(['cola_atencion_id', 'hospital_id'], 'pantallas_servicios_cola_hospital_fk')
                ->references(['id', 'hospital_id'])->on('colas_atencion')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pantallas_servicios');
        Schema::dropIfExists('turnos_llamados');
        Schema::dropIfExists('pantallas_digitales');
        Schema::dropIfExists('configuraciones_turnos');
        Schema::dropIfExists('turnos');
        Schema::dropIfExists('estados_atencion');
        Schema::dropIfExists('colas_atencion');
        Schema::dropIfExists('fichas');
        Schema::dropIfExists('episodios_clinicos');
        Schema::dropIfExists('citas');
    }
};
