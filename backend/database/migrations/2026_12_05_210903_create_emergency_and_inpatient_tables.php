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
        Schema::create('emergencias_ingresos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('modo_llegada', ['a_pie', 'ambulancia', 'referido', 'transferido', 'otro']);
            $table->string('procedencia')->nullable();
            $table->enum('estado', ['registrado', 'triaje', 'en_evaluacion', 'admitido', 'alta', 'transferido'])->default('registrado');
            $table->timestampTz('llegada_en')->useCurrent();
            $table->timestampTz('registrado_en')->useCurrent();
            $table->timestampsTz();
            $table->unique(['episodio_clinico_id', 'hospital_id']);
            $table->unique(['id', 'hospital_id'], 'emergencias_id_hospital_unique');
            $table->unique(['id', 'hospital_id', 'episodio_clinico_id'], 'emergencias_id_hospital_episodio_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'emergencias_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->index(['hospital_id', 'estado', 'llegada_en']);
        });

        Schema::create('emergencias_evaluaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('emergencia_ingreso_id');
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('consulta_medica_id')->nullable();
            $table->foreignId('evaluado_por_medico_id');
            $table->enum('tipo', ['primaria', 'secundaria', 'reevaluacion']);
            $table->enum('prioridad', ['inmediata', 'muy_urgente', 'urgente', 'menos_urgente', 'no_urgente']);
            $table->text('hallazgos')->nullable();
            $table->timestampTz('evaluado_en')->useCurrent();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id', 'episodio_clinico_id'], 'emergencias_evaluaciones_id_hospital_episodio_unique');
            $table->foreign(['emergencia_ingreso_id', 'hospital_id', 'episodio_clinico_id'], 'evaluaciones_emergencia_episodio_fk')
                ->references(['id', 'hospital_id', 'episodio_clinico_id'])->on('emergencias_ingresos')->restrictOnDelete();
            $table->foreign(['consulta_medica_id', 'hospital_id', 'episodio_clinico_id'], 'evaluaciones_consulta_episodio_fk')
                ->references(['id', 'hospital_id', 'episodio_clinico_id'])->on('consultas_medicas')->restrictOnDelete();
            $table->foreign(['evaluado_por_medico_id', 'hospital_id'], 'evaluaciones_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->index(['hospital_id', 'emergencia_ingreso_id', 'evaluado_en']);
        });

        Schema::create('ingresos_hospitalarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('evaluacion_emergencia_id')->nullable();
            $table->foreignId('solicitado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decidido_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('estado', ['solicitado', 'aceptado', 'rechazado', 'cancelado'])->default('solicitado');
            $table->text('motivo')->nullable();
            $table->timestampTz('solicitado_en')->useCurrent();
            $table->timestampTz('decidido_en')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id', 'episodio_clinico_id'], 'ingresos_id_hospital_episodio_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'ingresos_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->foreign(['evaluacion_emergencia_id', 'hospital_id', 'episodio_clinico_id'], 'ingresos_evaluacion_hospital_fk')
                ->references(['id', 'hospital_id', 'episodio_clinico_id'])->on('emergencias_evaluaciones')->restrictOnDelete();
            $table->index(['hospital_id', 'estado', 'solicitado_en']);
        });
        DB::statement(
            "ALTER TABLE ingresos_hospitalarios ADD CONSTRAINT ingresos_decision_check CHECK ((estado = 'solicitado' AND decidido_en IS NULL) OR (estado <> 'solicitado' AND decidido_en IS NOT NULL))"
        );

        Schema::create('hospitalizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('ingreso_hospitalario_id')->unique();
            $table->foreignId('episodio_clinico_id');
            $table->enum('estado', ['admitida', 'alta', 'cancelada'])->default('admitida');
            $table->timestampTz('admitido_en')->useCurrent();
            $table->timestampTz('alta_en')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'hospitalizaciones_id_hospital_unique');
            $table->unique(['id', 'hospital_id', 'episodio_clinico_id'], 'hospitalizaciones_id_hospital_episodio_unique');
            $table->foreign(['ingreso_hospitalario_id', 'hospital_id', 'episodio_clinico_id'], 'hospitalizaciones_ingreso_hospital_fk')
                ->references(['id', 'hospital_id', 'episodio_clinico_id'])->on('ingresos_hospitalarios')->restrictOnDelete();
            $table->index(['hospital_id', 'episodio_clinico_id', 'estado']);
        });
        DB::statement(
            'ALTER TABLE hospitalizaciones ADD CONSTRAINT hospitalizaciones_fechas_check CHECK (alta_en IS NULL OR alta_en >= admitido_en)'
        );
        DB::statement(
            "CREATE UNIQUE INDEX hospitalizaciones_episodio_activa_unique ON hospitalizaciones (hospital_id, episodio_clinico_id) WHERE estado = 'admitida'"
        );

        Schema::create('asignaciones_camas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('hospitalizacion_id');
            $table->foreignId('cama_id');
            $table->foreignId('asignada_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('liberada_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('asignada_en')->useCurrent();
            $table->timestampTz('liberada_en')->nullable();
            $table->string('motivo_liberacion')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id', 'hospitalizacion_id'], 'asignaciones_camas_id_hospital_estancia_unique');
            $table->foreign(['hospitalizacion_id', 'hospital_id'], 'asignaciones_hospitalizacion_hospital_fk')
                ->references(['id', 'hospital_id'])->on('hospitalizaciones')->restrictOnDelete();
            $table->foreign(['cama_id', 'hospital_id'], 'asignaciones_cama_hospital_fk')
                ->references(['id', 'hospital_id'])->on('camas')->restrictOnDelete();
            $table->index(['hospital_id', 'hospitalizacion_id', 'asignada_en']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX asignaciones_camas_cama_activa_unique ON asignaciones_camas (hospital_id, cama_id) WHERE liberada_en IS NULL'
        );
        DB::statement(
            'CREATE UNIQUE INDEX asignaciones_camas_estancia_activa_unique ON asignaciones_camas (hospital_id, hospitalizacion_id) WHERE liberada_en IS NULL'
        );
        DB::statement(
            'ALTER TABLE asignaciones_camas ADD CONSTRAINT asignaciones_camas_fechas_check CHECK (liberada_en IS NULL OR liberada_en >= asignada_en)'
        );

        Schema::create('traslados_hospitalarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('hospitalizacion_id');
            $table->foreignId('asignacion_origen_id');
            $table->foreignId('cama_destino_id');
            $table->foreignId('solicitado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('aceptado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('estado', ['solicitado', 'aceptado', 'completado', 'cancelado'])->default('solicitado');
            $table->string('motivo', 500);
            $table->timestampTz('solicitado_en')->useCurrent();
            $table->timestampTz('completado_en')->nullable();
            $table->timestampsTz();
            $table->foreign(['hospitalizacion_id', 'hospital_id'], 'traslados_hospitalizacion_hospital_fk')
                ->references(['id', 'hospital_id'])->on('hospitalizaciones')->restrictOnDelete();
            $table->foreign(['asignacion_origen_id', 'hospital_id', 'hospitalizacion_id'], 'traslados_asignacion_origen_fk')
                ->references(['id', 'hospital_id', 'hospitalizacion_id'])->on('asignaciones_camas')->restrictOnDelete();
            $table->foreign(['cama_destino_id', 'hospital_id'], 'traslados_cama_destino_hospital_fk')
                ->references(['id', 'hospital_id'])->on('camas')->restrictOnDelete();
            $table->index(['hospital_id', 'hospitalizacion_id', 'solicitado_en']);
        });
        DB::statement(
            "ALTER TABLE traslados_hospitalarios ADD CONSTRAINT traslados_estado_check CHECK ((estado = 'completado') = (completado_en IS NOT NULL))"
        );

        Schema::create('altas_hospitalarias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('hospitalizacion_id')->unique();
            $table->foreignId('responsable_medico_id');
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('destino', ['domicilio', 'referencia', 'transferencia', 'defuncion', 'otro']);
            $table->text('instrucciones')->nullable();
            $table->timestampTz('alta_en');
            $table->timestampsTz();
            $table->foreign(['hospitalizacion_id', 'hospital_id'], 'altas_hospitalizacion_hospital_fk')
                ->references(['id', 'hospital_id'])->on('hospitalizaciones')->restrictOnDelete();
            $table->foreign(['responsable_medico_id', 'hospital_id'], 'altas_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->index(['hospital_id', 'alta_en']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('altas_hospitalarias');
        Schema::dropIfExists('traslados_hospitalarios');
        Schema::dropIfExists('asignaciones_camas');
        Schema::dropIfExists('hospitalizaciones');
        Schema::dropIfExists('ingresos_hospitalarios');
        Schema::dropIfExists('emergencias_evaluaciones');
        Schema::dropIfExists('emergencias_ingresos');
    }
};
