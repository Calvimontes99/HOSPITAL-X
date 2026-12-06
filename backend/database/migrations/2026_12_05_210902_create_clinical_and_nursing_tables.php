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
        Schema::create('triajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('enfermero_id');
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('nivel_prioridad');
            $table->text('motivo_consulta');
            $table->text('evaluacion')->nullable();
            $table->enum('estado', ['pendiente', 'completado', 'cancelado'])->default('pendiente');
            $table->timestampTz('evaluado_en')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'triajes_id_hospital_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'triajes_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->foreign(['enfermero_id', 'hospital_id'], 'triajes_enfermero_hospital_fk')
                ->references(['id', 'hospital_id'])->on('enfermeros')->restrictOnDelete();
            $table->index(['hospital_id', 'estado', 'nivel_prioridad', 'created_at']);
        });
        DB::statement(
            "ALTER TABLE triajes ADD CONSTRAINT triajes_prioridad_estado_check CHECK (nivel_prioridad BETWEEN 1 AND 5 AND ((estado = 'pendiente' AND evaluado_en IS NULL) OR (estado <> 'pendiente' AND evaluado_en IS NOT NULL)))"
        );

        Schema::create('registros_enfermeria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('enfermero_id');
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('tipo', ['valoracion', 'intervencion', 'observacion', 'medicacion', 'procedimiento', 'otro']);
            $table->text('nota')->nullable();
            $table->timestampTz('registrado_en')->useCurrent();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'registros_enfermeria_id_hospital_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'registros_enfermeria_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->foreign(['enfermero_id', 'hospital_id'], 'registros_enfermeria_enfermero_hospital_fk')
                ->references(['id', 'hospital_id'])->on('enfermeros')->restrictOnDelete();
            $table->index(['hospital_id', 'episodio_clinico_id', 'registrado_en']);
        });

        Schema::create('valoraciones_enfermeria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('registro_enfermeria_id')->unique();
            $table->enum('nivel_consciencia', ['alerta', 'somnoliento', 'confuso', 'inconsciente', 'no_evaluado'])->default('no_evaluado');
            $table->enum('riesgo_caida', ['bajo', 'moderado', 'alto', 'no_evaluado'])->default('no_evaluado');
            $table->enum('movilidad', ['independiente', 'asistida', 'dependiente', 'no_evaluada'])->default('no_evaluada');
            $table->text('evaluacion_piel')->nullable();
            $table->text('observaciones')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'valoraciones_id_hospital_unique');
            $table->foreign(['registro_enfermeria_id', 'hospital_id'], 'valoraciones_registro_hospital_fk')
                ->references(['id', 'hospital_id'])->on('registros_enfermeria')->restrictOnDelete();
        });

        Schema::create('signos_vitales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('triaje_id')->nullable();
            $table->foreignId('valoracion_enfermeria_id')->nullable();
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('tipo', ['presion_sistolica', 'presion_diastolica', 'frecuencia_cardiaca', 'frecuencia_respiratoria', 'temperatura', 'saturacion_oxigeno', 'peso', 'talla', 'glucosa', 'dolor']);
            $table->decimal('valor', 12, 4);
            $table->string('unidad', 20);
            $table->timestampTz('medido_en')->useCurrent();
            $table->timestampsTz();
            $table->foreign(['triaje_id', 'hospital_id'], 'signos_vitales_triaje_hospital_fk')
                ->references(['id', 'hospital_id'])->on('triajes')->restrictOnDelete();
            $table->foreign(['valoracion_enfermeria_id', 'hospital_id'], 'signos_vitales_valoracion_hospital_fk')
                ->references(['id', 'hospital_id'])->on('valoraciones_enfermeria')->restrictOnDelete();
            $table->index(['hospital_id', 'triaje_id', 'tipo', 'medido_en']);
            $table->index(['hospital_id', 'valoracion_enfermeria_id', 'tipo', 'medido_en']);
        });
        DB::statement(
            'ALTER TABLE signos_vitales ADD CONSTRAINT signos_vitales_origen_check CHECK ((triaje_id IS NOT NULL) <> (valoracion_enfermeria_id IS NOT NULL))'
        );

        Schema::create('consultas_medicas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('medico_id');
            $table->foreignId('especialidad_id')->nullable()->constrained('especialidades')->restrictOnDelete();
            $table->foreignId('servicio_hospitalario_id');
            $table->enum('tipo', ['consulta', 'control', 'interconsulta', 'emergencia', 'otro'])->default('consulta');
            $table->enum('estado', ['en_curso', 'completada', 'cancelada'])->default('en_curso');
            $table->text('motivo_consulta')->nullable();
            $table->timestampTz('iniciada_en')->useCurrent();
            $table->timestampTz('finalizada_en')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'consultas_id_hospital_unique');
            $table->unique(['id', 'hospital_id', 'episodio_clinico_id'], 'consultas_id_hospital_episodio_unique');
            $table->unique(['id', 'hospital_id', 'medico_id'], 'consultas_id_hospital_medico_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'consultas_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->foreign(['medico_id', 'hospital_id'], 'consultas_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->foreign(['servicio_hospitalario_id', 'hospital_id'], 'consultas_servicio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
            $table->index(['hospital_id', 'medico_id', 'iniciada_en', 'estado']);
            $table->index(['hospital_id', 'episodio_clinico_id', 'iniciada_en']);
        });
        DB::statement(
            "ALTER TABLE consultas_medicas ADD CONSTRAINT consultas_medicas_cierre_check CHECK ((estado = 'en_curso' AND finalizada_en IS NULL) OR (estado <> 'en_curso' AND finalizada_en IS NOT NULL))"
        );

        Schema::create('diagnosticos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('consulta_medica_id')->nullable();
            $table->foreignId('catalogo_diagnostico_id')->constrained('catalogo_diagnosticos')->restrictOnDelete();
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('es_principal')->default(false);
            $table->enum('certeza', ['presuntivo', 'confirmado', 'descartado', 'resuelto'])->default('presuntivo');
            $table->text('observaciones')->nullable();
            $table->timestampTz('registrado_en')->useCurrent();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'diagnosticos_id_hospital_unique');
            $table->unique(['id', 'hospital_id', 'episodio_clinico_id'], 'diagnosticos_id_hospital_episodio_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'diagnosticos_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->foreign(['consulta_medica_id', 'hospital_id', 'episodio_clinico_id'], 'diagnosticos_consulta_hospital_episodio_fk')
                ->references(['id', 'hospital_id', 'episodio_clinico_id'])->on('consultas_medicas')->restrictOnDelete();
            $table->index(['hospital_id', 'episodio_clinico_id', 'certeza']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX diagnosticos_principal_consulta_unique ON diagnosticos (consulta_medica_id) WHERE es_principal AND consulta_medica_id IS NOT NULL'
        );
        DB::statement(
            'CREATE UNIQUE INDEX diagnosticos_principal_episodio_unique ON diagnosticos (episodio_clinico_id) WHERE es_principal AND consulta_medica_id IS NULL'
        );

        Schema::create('tratamientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('consulta_medica_id')->nullable();
            $table->foreignId('diagnostico_id')->nullable();
            $table->foreignId('indicado_por_medico_id');
            $table->string('tipo', 60);
            $table->text('descripcion');
            $table->enum('estado', ['indicado', 'en_curso', 'completado', 'suspendido', 'cancelado'])->default('indicado');
            $table->timestampTz('inicia_en')->nullable();
            $table->timestampTz('termina_en')->nullable();
            $table->timestampsTz();
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'tratamientos_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->foreign(['consulta_medica_id', 'hospital_id', 'episodio_clinico_id'], 'tratamientos_consulta_hospital_episodio_fk')
                ->references(['id', 'hospital_id', 'episodio_clinico_id'])->on('consultas_medicas')->restrictOnDelete();
            $table->foreign(['diagnostico_id', 'hospital_id', 'episodio_clinico_id'], 'tratamientos_diagnostico_hospital_episodio_fk')
                ->references(['id', 'hospital_id', 'episodio_clinico_id'])->on('diagnosticos')->restrictOnDelete();
            $table->foreign(['indicado_por_medico_id', 'hospital_id'], 'tratamientos_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->index(['hospital_id', 'episodio_clinico_id', 'estado']);
        });
        DB::statement(
            'ALTER TABLE tratamientos ADD CONSTRAINT tratamientos_fechas_check CHECK (termina_en IS NULL OR inicia_en IS NULL OR termina_en >= inicia_en)'
        );

        Schema::create('evoluciones_medicas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('consulta_medica_id');
            $table->foreignId('autor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('enmienda_de_id')->nullable();
            $table->text('contenido');
            $table->enum('estado', ['borrador', 'firmada', 'enmienda'])->default('borrador');
            $table->timestampTz('firmada_en')->nullable();
            $table->timestampTz('registrada_en')->useCurrent();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'evoluciones_id_hospital_unique');
            $table->foreign(['consulta_medica_id', 'hospital_id'], 'evoluciones_consulta_hospital_fk')
                ->references(['id', 'hospital_id'])->on('consultas_medicas')->restrictOnDelete();
            $table->foreign(['enmienda_de_id', 'hospital_id'], 'evoluciones_enmienda_hospital_fk')
                ->references(['id', 'hospital_id'])->on('evoluciones_medicas')->restrictOnDelete();
            $table->index(['hospital_id', 'consulta_medica_id', 'registrada_en']);
        });
        DB::statement(
            "ALTER TABLE evoluciones_medicas ADD CONSTRAINT evoluciones_firma_check CHECK ((estado = 'borrador' AND firmada_en IS NULL) OR (estado <> 'borrador' AND firmada_en IS NOT NULL))"
        );

        Schema::create('planes_cuidados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('responsable_enfermero_id');
            $table->enum('estado', ['activo', 'completado', 'cancelado'])->default('activo');
            $table->timestampTz('inicia_en')->useCurrent();
            $table->timestampTz('termina_en')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'planes_cuidados_id_hospital_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'planes_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->foreign(['responsable_enfermero_id', 'hospital_id'], 'planes_enfermero_hospital_fk')
                ->references(['id', 'hospital_id'])->on('enfermeros')->restrictOnDelete();
            $table->index(['hospital_id', 'episodio_clinico_id', 'estado']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX planes_cuidados_activo_unique ON planes_cuidados (hospital_id, episodio_clinico_id) WHERE estado = \'activo\''
        );
        DB::statement(
            'ALTER TABLE planes_cuidados ADD CONSTRAINT planes_cuidados_fechas_check CHECK (termina_en IS NULL OR termina_en >= inicia_en)'
        );

        Schema::create('planes_cuidados_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('plan_cuidados_id');
            $table->string('tipo', 40);
            $table->text('objetivo');
            $table->text('intervencion')->nullable();
            $table->timestampTz('programado_en')->nullable();
            $table->timestampTz('completado_en')->nullable();
            $table->enum('estado', ['pendiente', 'completado', 'omitido', 'cancelado'])->default('pendiente');
            $table->text('resultado')->nullable();
            $table->timestampsTz();
            $table->foreign(['plan_cuidados_id', 'hospital_id'], 'planes_items_plan_hospital_fk')
                ->references(['id', 'hospital_id'])->on('planes_cuidados')->restrictOnDelete();
            $table->index(['hospital_id', 'plan_cuidados_id', 'estado']);
        });

        Schema::create('procedimientos_enfermeria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('registro_enfermeria_id');
            $table->foreignId('realizado_por_enfermero_id');
            $table->string('codigo', 40)->nullable();
            $table->string('nombre');
            $table->text('resultado')->nullable();
            $table->timestampTz('realizado_en')->useCurrent();
            $table->timestampsTz();
            $table->foreign(['registro_enfermeria_id', 'hospital_id'], 'procedimientos_registro_hospital_fk')
                ->references(['id', 'hospital_id'])->on('registros_enfermeria')->restrictOnDelete();
            $table->foreign(['realizado_por_enfermero_id', 'hospital_id'], 'procedimientos_enfermero_hospital_fk')
                ->references(['id', 'hospital_id'])->on('enfermeros')->restrictOnDelete();
            $table->index(['hospital_id', 'registro_enfermeria_id', 'realizado_en']);
        });

        Schema::create('balance_hidrico', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('registro_enfermeria_id');
            $table->enum('tipo', ['ingreso', 'egreso']);
            $table->string('fuente', 120);
            $table->decimal('volumen', 12, 3);
            $table->string('unidad', 20)->default('ml');
            $table->timestampTz('ocurrido_en');
            $table->timestampsTz();
            $table->foreign(['registro_enfermeria_id', 'hospital_id'], 'balance_registro_hospital_fk')
                ->references(['id', 'hospital_id'])->on('registros_enfermeria')->restrictOnDelete();
            $table->index(['hospital_id', 'registro_enfermeria_id', 'ocurrido_en']);
        });
        DB::statement('ALTER TABLE balance_hidrico ADD CONSTRAINT balance_hidrico_volumen_check CHECK (volumen > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('balance_hidrico');
        Schema::dropIfExists('procedimientos_enfermeria');
        Schema::dropIfExists('planes_cuidados_items');
        Schema::dropIfExists('planes_cuidados');
        Schema::dropIfExists('evoluciones_medicas');
        Schema::dropIfExists('tratamientos');
        Schema::dropIfExists('diagnosticos');
        Schema::dropIfExists('consultas_medicas');
        Schema::dropIfExists('signos_vitales');
        Schema::dropIfExists('valoraciones_enfermeria');
        Schema::dropIfExists('registros_enfermeria');
        Schema::dropIfExists('triajes');
    }
};
