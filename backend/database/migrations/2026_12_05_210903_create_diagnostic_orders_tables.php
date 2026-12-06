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
        Schema::create('catalogo_estudios', function (Blueprint $table) {
            $table->id();
            $table->string('sistema_codificacion', 40)->default('local');
            $table->string('codigo', 50);
            $table->string('nombre');
            $table->enum('tipo', ['laboratorio', 'imagen']);
            $table->text('descripcion')->nullable();
            $table->boolean('requiere_ayuno')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestampsTz();
            $table->unique(['sistema_codificacion', 'codigo']);
            $table->index(['tipo', 'activo', 'nombre']);
        });

        Schema::create('ordenes_medicas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id');
            $table->foreignId('consulta_medica_id');
            $table->foreignId('medico_ordenante_id');
            $table->string('codigo_orden', 50);
            $table->enum('prioridad', ['rutina', 'urgente', 'stat'])->default('rutina');
            $table->enum('estado', ['borrador', 'ordenada', 'en_proceso', 'completada', 'cancelada'])->default('borrador');
            $table->timestampTz('ordenada_en')->nullable();
            $table->text('indicaciones')->nullable();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo_orden']);
            $table->unique(['id', 'hospital_id'], 'ordenes_medicas_id_hospital_unique');
            $table->unique(['id', 'hospital_id', 'consulta_medica_id'], 'ordenes_medicas_id_consulta_hospital_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id'], 'ordenes_episodio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->foreign(['consulta_medica_id', 'hospital_id', 'episodio_clinico_id'], 'ordenes_consulta_episodio_fk')
                ->references(['id', 'hospital_id', 'episodio_clinico_id'])->on('consultas_medicas')->restrictOnDelete();
            $table->foreign(['medico_ordenante_id', 'hospital_id'], 'ordenes_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->index(['hospital_id', 'episodio_clinico_id', 'estado', 'created_at']);
        });
        DB::statement(
            "ALTER TABLE ordenes_medicas ADD CONSTRAINT ordenes_estado_fecha_check CHECK ((estado = 'borrador' AND ordenada_en IS NULL) OR (estado <> 'borrador' AND ordenada_en IS NOT NULL))"
        );

        Schema::create('ordenes_medicas_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('orden_medica_id');
            $table->foreignId('estudio_id')->constrained('catalogo_estudios')->restrictOnDelete();
            $table->enum('estado', ['ordenado', 'en_proceso', 'completado', 'cancelado'])->default('ordenado');
            $table->text('indicaciones')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'ordenes_items_id_hospital_unique');
            $table->foreign(['orden_medica_id', 'hospital_id'], 'ordenes_items_orden_hospital_fk')
                ->references(['id', 'hospital_id'])->on('ordenes_medicas')->restrictOnDelete();
            $table->index(['hospital_id', 'estudio_id', 'estado']);
        });

        Schema::create('ordenes_laboratorio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('orden_medica_item_id')->unique();
            $table->enum('estado', ['ordenada', 'pendiente_muestra', 'recolectada', 'en_proceso', 'resultada', 'verificada', 'cancelada'])->default('ordenada');
            $table->boolean('ayuno_requerido')->default(false);
            $table->text('observaciones')->nullable();
            $table->timestampTz('recolectada_en')->nullable();
            $table->timestampTz('resultada_en')->nullable();
            $table->timestampTz('verificada_en')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'ordenes_lab_id_hospital_unique');
            $table->foreign(['orden_medica_item_id', 'hospital_id'], 'ordenes_lab_item_hospital_fk')
                ->references(['id', 'hospital_id'])->on('ordenes_medicas_items')->restrictOnDelete();
            $table->index(['hospital_id', 'estado', 'created_at']);
        });

        Schema::create('muestras_laboratorio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('orden_laboratorio_id');
            $table->foreignId('recolectada_por_personal_id')->nullable();
            $table->string('codigo_barras', 80);
            $table->string('tipo_muestra', 80);
            $table->enum('estado', ['pendiente', 'recolectada', 'recibida', 'rechazada', 'procesada'])->default('pendiente');
            $table->timestampTz('recolectada_en')->nullable();
            $table->timestampTz('recibida_en')->nullable();
            $table->text('motivo_rechazo')->nullable();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo_barras']);
            $table->unique(['id', 'hospital_id', 'orden_laboratorio_id'], 'muestras_id_hospital_orden_unique');
            $table->foreign(['orden_laboratorio_id', 'hospital_id'], 'muestras_orden_lab_hospital_fk')
                ->references(['id', 'hospital_id'])->on('ordenes_laboratorio')->restrictOnDelete();
            $table->foreign(['recolectada_por_personal_id', 'hospital_id'], 'muestras_personal_hospital_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
            $table->index(['hospital_id', 'orden_laboratorio_id', 'estado']);
        });

        Schema::create('resultados_laboratorio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('orden_laboratorio_id');
            $table->foreignId('muestra_id');
            $table->foreignId('verificado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('analito', 120);
            $table->decimal('valor_numerico', 16, 6)->nullable();
            $table->text('valor_textual')->nullable();
            $table->string('unidad', 30)->nullable();
            $table->string('referencia', 120)->nullable();
            $table->enum('anormalidad', ['normal', 'bajo', 'alto', 'critico', 'no_aplica'])->default('no_aplica');
            $table->enum('estado', ['borrador', 'final', 'verificado', 'enmendado'])->default('borrador');
            $table->timestampTz('resultado_en')->useCurrent();
            $table->timestampTz('verificado_en')->nullable();
            $table->text('comentario')->nullable();
            $table->timestampsTz();
            $table->foreign(['orden_laboratorio_id', 'hospital_id'], 'resultados_lab_orden_hospital_fk')
                ->references(['id', 'hospital_id'])->on('ordenes_laboratorio')->restrictOnDelete();
            $table->foreign(['muestra_id', 'hospital_id', 'orden_laboratorio_id'], 'resultados_lab_muestra_orden_fk')
                ->references(['id', 'hospital_id', 'orden_laboratorio_id'])->on('muestras_laboratorio')->restrictOnDelete();
            $table->index(['hospital_id', 'orden_laboratorio_id', 'analito']);
        });
        DB::statement(
            'ALTER TABLE resultados_laboratorio ADD CONSTRAINT resultados_lab_valor_check CHECK ((valor_numerico IS NOT NULL) <> (valor_textual IS NOT NULL))'
        );
        DB::statement(
            "ALTER TABLE resultados_laboratorio ADD CONSTRAINT resultados_lab_verificacion_check CHECK ((estado IN ('verificado', 'enmendado')) = (verificado_en IS NOT NULL))"
        );

        Schema::create('ordenes_imagen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('orden_medica_item_id')->unique();
            $table->string('modalidad', 60);
            $table->enum('estado', ['ordenada', 'programada', 'en_proceso', 'realizada', 'informada', 'cancelada'])->default('ordenada');
            $table->timestampTz('programada_en')->nullable();
            $table->timestampTz('realizada_en')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'ordenes_imagen_id_hospital_unique');
            $table->foreign(['orden_medica_item_id', 'hospital_id'], 'ordenes_imagen_item_hospital_fk')
                ->references(['id', 'hospital_id'])->on('ordenes_medicas_items')->restrictOnDelete();
            $table->index(['hospital_id', 'estado', 'programada_en']);
        });

        Schema::create('resultados_imagen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('orden_imagen_id')->unique();
            $table->foreignId('radiologo_medico_id')->nullable();
            $table->text('hallazgos');
            $table->text('impresion_diagnostica');
            $table->enum('estado', ['borrador', 'firmado', 'enmendado'])->default('borrador');
            $table->timestampTz('informado_en')->useCurrent();
            $table->timestampTz('firmado_en')->nullable();
            $table->timestampsTz();
            $table->foreign(['orden_imagen_id', 'hospital_id'], 'resultados_imagen_orden_hospital_fk')
                ->references(['id', 'hospital_id'])->on('ordenes_imagen')->restrictOnDelete();
            $table->foreign(['radiologo_medico_id', 'hospital_id'], 'resultados_imagen_medico_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
            $table->index(['hospital_id', 'informado_en']);
        });
        DB::statement(
            "ALTER TABLE resultados_imagen ADD CONSTRAINT resultados_imagen_firma_check CHECK ((estado = 'borrador') = (firmado_en IS NULL))"
        );

        Schema::create('archivos_medicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id')->nullable();
            $table->foreignId('cargado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disco', 40);
            $table->string('ruta');
            $table->string('nombre_original');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('tamano_bytes');
            $table->char('sha256', 64);
            $table->boolean('cifrado')->default(true);
            $table->enum('estado', ['activo', 'archivado', 'anulado'])->default('activo');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'sha256']);
            $table->foreign(['episodio_clinico_id', 'hospital_id', 'paciente_id'], 'archivos_episodio_paciente_hospital_fk')
                ->references(['id', 'hospital_id', 'paciente_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->index(['hospital_id', 'paciente_id', 'created_at']);
        });
        DB::statement('ALTER TABLE archivos_medicos ADD CONSTRAINT archivos_tamano_check CHECK (tamano_bytes > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('archivos_medicos');
        Schema::dropIfExists('resultados_imagen');
        Schema::dropIfExists('ordenes_imagen');
        Schema::dropIfExists('resultados_laboratorio');
        Schema::dropIfExists('muestras_laboratorio');
        Schema::dropIfExists('ordenes_laboratorio');
        Schema::dropIfExists('ordenes_medicas_items');
        Schema::dropIfExists('ordenes_medicas');
        Schema::dropIfExists('catalogo_estudios');
    }
};
