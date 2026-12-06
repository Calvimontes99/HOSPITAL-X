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
            Schema::create('pacientes', function (Blueprint $table) {
            $table->id();
                $table->string('codigo_paciente', 40)->unique();
                $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
                $table->string('nombres')->nullable();
                $table->string('apellidos')->nullable();
                $table->string('segundo_apellido')->nullable();
                $table->date('fecha_nacimiento')->nullable();
                $table->enum('sexo', ['femenino', 'masculino', 'intersexual', 'desconocido'])->default('desconocido');
                $table->string('genero')->nullable();
                $table->string('nacionalidad', 2)->nullable();
                $table->enum('estado_identidad', ['temporal', 'no_verificada', 'verificada'])->default('no_verificada');
                $table->enum('estado', ['activo', 'inactivo', 'fallecido', 'fusionado'])->default('activo');
                $table->foreignId('fusionado_en_paciente_id')->nullable()->constrained('pacientes')->restrictOnDelete();
                $table->timestampTz('fallecido_en')->nullable();
                $table->timestampsTz();
                $table->unique(['id', 'estado'], 'pacientes_id_estado_unique');
                $table->index(['apellidos', 'nombres']);
            });
            DB::statement(
                "ALTER TABLE pacientes ADD CONSTRAINT pacientes_fusion_check CHECK ((estado = 'fusionado') = (fusionado_en_paciente_id IS NOT NULL) AND (fusionado_en_paciente_id IS NULL OR fusionado_en_paciente_id <> id))"
            );

            Schema::create('pacientes_documentos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
                $table->enum('tipo_documento', ['ci', 'pasaporte', 'otro']);
                $table->char('pais_emisor', 2)->default('BO');
                $table->string('numero_documento');
                $table->string('complemento')->nullable();
                $table->string('numero_normalizado')->storedAs("regexp_replace(upper(btrim(numero_documento)), '[^[:alnum:]]', '', 'g')");
                $table->string('complemento_normalizado')->storedAs("regexp_replace(upper(btrim(coalesce(complemento, ''))), '[^[:alnum:]]', '', 'g')");
                $table->boolean('es_principal')->default(false);
                $table->boolean('activo')->default(true);
                $table->timestampTz('verificado_en')->nullable();
                $table->date('vigente_hasta')->nullable();
                $table->timestampsTz();
                $table->index(['paciente_id', 'activo']);
                $table->index(['tipo_documento', 'pais_emisor', 'numero_normalizado']);
            });
            DB::statement(
                'CREATE UNIQUE INDEX pacientes_documentos_identidad_activa_unique ON pacientes_documentos (tipo_documento, pais_emisor, numero_normalizado, complemento_normalizado) WHERE activo'
            );
            DB::statement(
                'CREATE UNIQUE INDEX pacientes_documentos_principal_activo_unique ON pacientes_documentos (paciente_id) WHERE es_principal AND activo'
            );
            DB::statement(
                "ALTER TABLE pacientes_documentos ADD CONSTRAINT pacientes_documentos_numero_check CHECK (numero_normalizado <> '')"
            );

            Schema::create('pacientes_contactos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
                $table->enum('tipo', ['telefono', 'correo', 'direccion', 'otro']);
                $table->string('etiqueta', 80)->nullable();
                $table->string('valor');
                $table->boolean('es_principal')->default(false);
                $table->boolean('activo')->default(true);
                $table->timestampTz('verificado_en')->nullable();
                $table->timestampsTz();
                $table->index(['paciente_id', 'tipo', 'activo']);
            });
            DB::statement(
                'CREATE UNIQUE INDEX pacientes_contactos_principal_activo_unique ON pacientes_contactos (paciente_id, tipo) WHERE es_principal AND activo'
            );

            Schema::create('pacientes_responsables', function (Blueprint $table) {
                $table->id();
                $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
                $table->foreignId('paciente_relacionado_id')->nullable()->constrained('pacientes')->restrictOnDelete();
                $table->string('nombre_externo')->nullable();
                $table->string('telefono_externo', 40)->nullable();
                $table->string('relacion', 80);
                $table->boolean('responsable_legal')->default(false);
                $table->date('vigente_desde')->nullable();
                $table->date('vigente_hasta')->nullable();
                $table->timestampsTz();
                $table->index(['paciente_id', 'responsable_legal']);
            });
            DB::statement(
                "ALTER TABLE pacientes_responsables ADD CONSTRAINT pacientes_responsable_identidad_check CHECK ((paciente_relacionado_id IS NOT NULL) <> (nombre_externo IS NOT NULL) AND (vigente_hasta IS NULL OR vigente_desde IS NULL OR vigente_hasta >= vigente_desde) AND (paciente_relacionado_id IS NULL OR paciente_relacionado_id <> paciente_id))"
            );

            Schema::create('pacientes_identificaciones_temporales', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
                $table->foreignId('resuelto_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('codigo_temporal', 50);
                $table->enum('estado', ['activa', 'resuelta', 'anulada'])->default('activa');
                $table->timestampTz('emitida_en')->useCurrent();
                $table->timestampTz('resuelta_en')->nullable();
                $table->timestampsTz();
                $table->unique(['hospital_id', 'codigo_temporal']);
                $table->index(['hospital_id', 'estado', 'emitida_en']);
            });
            DB::statement(
                "ALTER TABLE pacientes_identificaciones_temporales ADD CONSTRAINT pacientes_identificacion_temporal_estado_check CHECK ((estado = 'resuelta') = (resuelta_en IS NOT NULL))"
            );

            Schema::create('pacientes_alertas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
                $table->foreignId('creado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->enum('tipo', ['clinica', 'administrativa', 'alergia', 'riesgo', 'otra']);
                $table->enum('severidad', ['informativa', 'advertencia', 'critica'])->default('advertencia');
                $table->string('titulo', 160);
                $table->text('detalle');
                $table->timestampTz('vigente_desde')->useCurrent();
                $table->timestampTz('vigente_hasta')->nullable();
                $table->enum('estado', ['activa', 'resuelta', 'anulada'])->default('activa');
                $table->timestampsTz();
                $table->index(['hospital_id', 'paciente_id', 'estado', 'severidad']);
            });
            DB::statement(
                'ALTER TABLE pacientes_alertas ADD CONSTRAINT pacientes_alertas_vigencia_check CHECK (vigente_hasta IS NULL OR vigente_hasta > vigente_desde)'
            );

            Schema::create('historias_clinicas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('paciente_id')->unique()->constrained('pacientes')->restrictOnDelete();
                $table->string('numero_historia', 50)->unique();
                $table->enum('estado', ['activa', 'cerrada', 'archivada'])->default('activa');
                $table->timestampTz('abierta_en')->useCurrent();
                $table->timestampTz('cerrada_en')->nullable();
                $table->timestampsTz();
            });
            DB::statement(
                "ALTER TABLE historias_clinicas ADD CONSTRAINT historias_clinicas_cierre_check CHECK ((estado = 'activa' AND cerrada_en IS NULL) OR (estado <> 'activa'))"
            );

            Schema::create('antecedentes_medicos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('historia_clinica_id')->constrained('historias_clinicas')->restrictOnDelete();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->enum('tipo', ['personal', 'familiar', 'quirurgico', 'obstetrico', 'social', 'otro']);
                $table->text('descripcion');
                $table->date('fecha_inicio')->nullable();
                $table->date('fecha_fin')->nullable();
                $table->boolean('verificado')->default(false);
                $table->timestampsTz();
                $table->index(['historia_clinica_id', 'tipo']);
            });
            DB::statement(
                'ALTER TABLE antecedentes_medicos ADD CONSTRAINT antecedentes_medicos_fechas_check CHECK (fecha_fin IS NULL OR fecha_inicio IS NULL OR fecha_fin >= fecha_inicio)'
            );

            Schema::create('catalogo_diagnosticos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('diagnostico_padre_id')->nullable()->constrained('catalogo_diagnosticos')->restrictOnDelete();
                $table->string('sistema_codificacion', 40);
                $table->string('codigo', 40);
                $table->string('descripcion');
                $table->boolean('activo')->default(true);
                $table->timestampsTz();
                $table->unique(['sistema_codificacion', 'codigo']);
                $table->index(['diagnostico_padre_id', 'activo']);
            });

            Schema::create('alergias', function (Blueprint $table) {
                $table->id();
                $table->foreignId('historia_clinica_id')->constrained('historias_clinicas')->restrictOnDelete();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('sustancia');
                $table->string('reaccion')->nullable();
                $table->enum('severidad', ['leve', 'moderada', 'grave', 'desconocida'])->default('desconocida');
                $table->enum('estado', ['activa', 'inactiva', 'ingresada_por_error'])->default('activa');
                $table->timestampTz('verificada_en')->nullable();
                $table->text('observaciones')->nullable();
                $table->timestampsTz();
                $table->index(['historia_clinica_id', 'estado']);
            });

            Schema::create('enfermedades_cronicas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('historia_clinica_id')->constrained('historias_clinicas')->restrictOnDelete();
                $table->foreignId('diagnostico_id')->constrained('catalogo_diagnosticos')->restrictOnDelete();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->date('diagnosticada_en')->nullable();
                $table->date('resuelta_en')->nullable();
                $table->enum('estado', ['activa', 'resuelta', 'en_remision'])->default('activa');
                $table->text('observaciones')->nullable();
                $table->timestampsTz();
                $table->index(['historia_clinica_id', 'estado']);
            });
            DB::statement(
                "CREATE UNIQUE INDEX enfermedades_cronicas_activas_unique ON enfermedades_cronicas (historia_clinica_id, diagnostico_id) WHERE estado = 'activa'"
            );
            DB::statement(
                'ALTER TABLE enfermedades_cronicas ADD CONSTRAINT enfermedades_cronicas_fechas_check CHECK (resuelta_en IS NULL OR diagnosticada_en IS NULL OR resuelta_en >= diagnosticada_en)'
            );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enfermedades_cronicas');
        Schema::dropIfExists('alergias');
        Schema::dropIfExists('catalogo_diagnosticos');
        Schema::dropIfExists('antecedentes_medicos');
        Schema::dropIfExists('historias_clinicas');
        Schema::dropIfExists('pacientes_alertas');
        Schema::dropIfExists('pacientes_identificaciones_temporales');
        Schema::dropIfExists('pacientes_responsables');
        Schema::dropIfExists('pacientes_contactos');
        Schema::dropIfExists('pacientes_documentos');
        Schema::dropIfExists('pacientes');
    }
};
