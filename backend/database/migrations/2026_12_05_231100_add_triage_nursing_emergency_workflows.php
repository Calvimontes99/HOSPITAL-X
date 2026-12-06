<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('protocolos_triaje', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->string('codigo', 40);
            $table->string('version', 30);
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->jsonb('signos_requeridos');
            $table->enum('estado', ['borrador', 'activo', 'retirado'])->default('borrador');
            $table->foreignId('creado_por_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('aprobado_por_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('activado_en')->nullable();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo', 'version'], 'protocolos_triaje_version_unique');
            $table->unique(['id', 'hospital_id'], 'protocolos_triaje_id_hospital_unique');
        });
        DB::statement(
            "ALTER TABLE protocolos_triaje ADD CONSTRAINT protocolos_triaje_approval_check CHECK ((estado = 'borrador' AND aprobado_por_user_id IS NULL AND activado_en IS NULL) OR (estado <> 'borrador' AND aprobado_por_user_id IS NOT NULL AND activado_en IS NOT NULL))"
        );
        DB::statement(
            "CREATE UNIQUE INDEX protocolos_triaje_activo_unique ON protocolos_triaje (hospital_id) WHERE estado = 'activo'"
        );

        Schema::create('niveles_prioridad_triaje', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('protocolo_triaje_id');
            $table->unsignedSmallInteger('nivel_prioridad');
            $table->string('codigo', 40);
            $table->string('nombre');
            $table->text('criterios');
            $table->timestampsTz();
            $table->unique(['protocolo_triaje_id', 'nivel_prioridad'], 'triaje_niveles_protocolo_nivel_unique');
            $table->unique(['protocolo_triaje_id', 'codigo'], 'triaje_niveles_protocolo_codigo_unique');
            $table->foreign(['protocolo_triaje_id', 'hospital_id'], 'triaje_niveles_protocolo_hospital_fk')
                ->references(['id', 'hospital_id'])->on('protocolos_triaje')->restrictOnDelete();
        });
        DB::statement(
            'ALTER TABLE niveles_prioridad_triaje ADD CONSTRAINT niveles_prioridad_triaje_nivel_check CHECK (nivel_prioridad BETWEEN 1 AND 5)'
        );

        Schema::table('triajes', function (Blueprint $table): void {
            $table->foreignId('protocolo_triaje_id')->nullable();
            $table->string('idempotency_key', 36)->nullable();
            $table->string('idempotency_hash', 64)->nullable();
            $table->foreign(['protocolo_triaje_id', 'hospital_id'], 'triajes_protocolo_hospital_fk')
                ->references(['id', 'hospital_id'])->on('protocolos_triaje')->restrictOnDelete();
        });
        DB::statement(
            'CREATE UNIQUE INDEX triajes_idempotency_unique ON triajes (hospital_id, idempotency_key) WHERE idempotency_key IS NOT NULL'
        );
        DB::statement(
            "CREATE UNIQUE INDEX triajes_pendiente_episodio_unique ON triajes (hospital_id, episodio_clinico_id) WHERE estado = 'pendiente'"
        );

        Schema::table('signos_vitales', function (Blueprint $table): void {
            $table->string('idempotency_key', 36)->nullable();
            $table->string('idempotency_hash', 64)->nullable();
        });
        DB::statement(
            'CREATE UNIQUE INDEX signos_vitales_idempotency_unique ON signos_vitales (hospital_id, idempotency_key) WHERE idempotency_key IS NOT NULL'
        );

        Schema::table('registros_enfermeria', function (Blueprint $table): void {
            $table->string('idempotency_key', 36)->nullable();
            $table->string('idempotency_hash', 64)->nullable();
        });
        DB::statement(
            'CREATE UNIQUE INDEX enfermeria_idempotency_unique ON registros_enfermeria (hospital_id, idempotency_key) WHERE idempotency_key IS NOT NULL'
        );

        Schema::table('planes_cuidados_items', function (Blueprint $table): void {
            $table->string('idempotency_key', 36)->nullable();
            $table->string('idempotency_hash', 64)->nullable();
        });
        DB::statement(
            'CREATE UNIQUE INDEX plan_cuidados_item_idempotency_unique ON planes_cuidados_items (hospital_id, idempotency_key) WHERE idempotency_key IS NOT NULL'
        );

        Schema::table('emergencias_ingresos', function (Blueprint $table): void {
            $table->foreignId('servicio_hospitalario_id')->nullable();
            $table->foreignId('responsable_personal_hospitalario_id')->nullable();
            $table->foreign(['servicio_hospitalario_id', 'hospital_id'], 'emergencias_servicio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
            $table->foreign(['responsable_personal_hospitalario_id', 'hospital_id'], 'emergencias_responsable_hospital_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
        });

        Schema::create('emergencias_eventos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('emergencia_ingreso_id');
            $table->enum('tipo', [
                'ingreso_registrado',
                'estado_cambiado',
                'traslado',
                'asignacion_actualizada',
                'evaluacion_registrada',
            ]);
            $table->string('estado_anterior', 30)->nullable();
            $table->string('estado_nuevo', 30)->nullable();
            $table->foreignId('servicio_origen_id')->nullable();
            $table->foreignId('servicio_destino_id')->nullable();
            $table->foreignId('responsable_anterior_id')->nullable();
            $table->foreignId('responsable_nuevo_id')->nullable();
            $table->foreignId('realizado_por_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('motivo')->nullable();
            $table->jsonb('detalles')->nullable();
            $table->timestampTz('ocurrido_en');
            $table->timestampsTz();
            $table->foreign(['emergencia_ingreso_id', 'hospital_id'], 'emergencias_eventos_ingreso_hospital_fk')
                ->references(['id', 'hospital_id'])->on('emergencias_ingresos')->restrictOnDelete();
            $table->foreign(['servicio_origen_id', 'hospital_id'], 'emergencias_eventos_origen_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
            $table->foreign(['servicio_destino_id', 'hospital_id'], 'emergencias_eventos_destino_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
            $table->foreign(['responsable_anterior_id', 'hospital_id'], 'emergencias_eventos_responsable_anterior_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
            $table->foreign(['responsable_nuevo_id', 'hospital_id'], 'emergencias_eventos_responsable_nuevo_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
            $table->index(['hospital_id', 'emergencia_ingreso_id', 'ocurrido_en'], 'emergencias_eventos_historial_index');
        });
        DB::statement(
            "ALTER TABLE emergencias_eventos ADD CONSTRAINT emergencias_eventos_payload_check CHECK ((tipo = 'traslado' AND servicio_destino_id IS NOT NULL) OR (tipo <> 'traslado'))"
        );
        DB::statement(
            <<<'SQL'
                INSERT INTO emergencias_eventos (
                    hospital_id, emergencia_ingreso_id, tipo, estado_nuevo, servicio_destino_id,
                    responsable_nuevo_id, realizado_por_user_id, ocurrido_en, created_at, updated_at
                )
                SELECT hospital_id, id, 'ingreso_registrado', estado, servicio_hospitalario_id,
                    responsable_personal_hospitalario_id, registrado_por_user_id, registrado_en, now(), now()
                FROM emergencias_ingresos
            SQL
        );
        DB::unprepared(
            'CREATE TRIGGER emergencias_eventos_inmutable BEFORE UPDATE OR DELETE ON emergencias_eventos FOR EACH ROW EXECUTE FUNCTION impedir_modificacion_registro_inmutable()'
        );
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS emergencias_eventos_inmutable ON emergencias_eventos');
        Schema::dropIfExists('emergencias_eventos');

        Schema::table('emergencias_ingresos', function (Blueprint $table): void {
            $table->dropForeign('emergencias_responsable_hospital_fk');
            $table->dropForeign('emergencias_servicio_hospital_fk');
            $table->dropColumn(['servicio_hospitalario_id', 'responsable_personal_hospitalario_id']);
        });

        DB::statement('DROP INDEX IF EXISTS enfermeria_idempotency_unique');
        Schema::table('registros_enfermeria', function (Blueprint $table): void {
            $table->dropColumn(['idempotency_key', 'idempotency_hash']);
        });

        DB::statement('DROP INDEX IF EXISTS plan_cuidados_item_idempotency_unique');
        Schema::table('planes_cuidados_items', function (Blueprint $table): void {
            $table->dropColumn(['idempotency_key', 'idempotency_hash']);
        });

        DB::statement('DROP INDEX IF EXISTS triajes_pendiente_episodio_unique');
        DB::statement('DROP INDEX IF EXISTS triajes_idempotency_unique');
        Schema::table('triajes', function (Blueprint $table): void {
            $table->dropForeign('triajes_protocolo_hospital_fk');
            $table->dropColumn(['protocolo_triaje_id', 'idempotency_key', 'idempotency_hash']);
        });

        DB::statement('DROP INDEX IF EXISTS signos_vitales_idempotency_unique');
        Schema::table('signos_vitales', function (Blueprint $table): void {
            $table->dropColumn(['idempotency_key', 'idempotency_hash']);
        });

        Schema::dropIfExists('niveles_prioridad_triaje');
        DB::statement('DROP INDEX IF EXISTS protocolos_triaje_activo_unique');
        Schema::dropIfExists('protocolos_triaje');
    }
};
