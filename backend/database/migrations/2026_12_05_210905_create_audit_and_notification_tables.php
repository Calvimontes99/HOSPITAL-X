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
            Schema::create('auditoria_operaciones', function (Blueprint $table) {
            $table->id();
                $table->foreignId('hospital_id')->nullable()->constrained('sedes')->restrictOnDelete();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->foreign('actor_user_id', 'auditoria_actor_user_fk')
                    ->references('id')->on('users')->restrictOnDelete();
                $table->string('accion', 80);
                $table->string('entidad_tipo', 120);
                $table->unsignedBigInteger('entidad_id')->nullable();
                $table->jsonb('estado_anterior')->nullable();
                $table->jsonb('estado_nuevo')->nullable();
                $table->string('correlation_id', 100)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestampTz('ocurrido_en')->useCurrent();
                $table->index(['hospital_id', 'entidad_tipo', 'entidad_id', 'ocurrido_en'], 'auditoria_entidad_ocurrido_index');
                $table->index(['actor_user_id', 'ocurrido_en']);
                $table->index('correlation_id');
            });
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION impedir_modificacion_registro_inmutable() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'Los registros de auditoria e inventario son inmutables';
                END;
                $$ LANGUAGE plpgsql
            SQL);
            DB::unprepared(
                'CREATE TRIGGER auditoria_operaciones_inmutable BEFORE UPDATE OR DELETE ON auditoria_operaciones FOR EACH ROW EXECUTE FUNCTION impedir_modificacion_registro_inmutable()'
            );
            DB::unprepared(
                'CREATE TRIGGER movimientos_inventario_inmutable BEFORE UPDATE OR DELETE ON movimientos_inventario FOR EACH ROW EXECUTE FUNCTION impedir_modificacion_registro_inmutable()'
            );

            Schema::create('accesos_historial_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('recurso_tipo', 120);
                $table->unsignedBigInteger('recurso_id')->nullable();
                $table->enum('accion', ['lectura', 'creacion', 'actualizacion', 'exportacion', 'impresion']);
                $table->text('motivo')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestampTz('accedido_en')->useCurrent();
                $table->index(['hospital_id', 'paciente_id', 'accedido_en']);
                $table->index(['user_id', 'accedido_en']);
                $table->index(['recurso_tipo', 'recurso_id', 'accedido_en']);
            });

            Schema::create('notificaciones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->nullable()->constrained('sedes')->restrictOnDelete();
                $table->foreignId('creado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('tipo_evento', 100);
                $table->string('titulo', 180);
                $table->text('contenido')->nullable();
                $table->jsonb('carga_util')->nullable();
                $table->timestampTz('programada_en')->nullable();
                $table->timestampTz('creada_en')->useCurrent();
                $table->timestampsTz();
                $table->index(['hospital_id', 'tipo_evento', 'programada_en']);
            });

            Schema::create('notificaciones_usuarios', function (Blueprint $table) {
                $table->id();
                $table->foreignId('notificacion_id')->constrained('notificaciones')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->enum('canal', ['portal', 'correo', 'sms', 'push']);
                $table->enum('estado', ['pendiente', 'enviada', 'entregada', 'leida', 'fallida'])->default('pendiente');
                $table->unsignedSmallInteger('intentos')->default(0);
                $table->string('referencia_proveedor', 180)->nullable();
                $table->timestampTz('enviada_en')->nullable();
                $table->timestampTz('leida_en')->nullable();
                $table->text('error')->nullable();
                $table->timestampsTz();
                $table->unique(['notificacion_id', 'user_id', 'canal']);
                $table->index(['user_id', 'estado', 'created_at']);
            });
            DB::statement(
                "ALTER TABLE notificaciones_usuarios ADD CONSTRAINT notificaciones_usuarios_fechas_check CHECK (intentos >= 0 AND (estado NOT IN ('enviada', 'entregada', 'leida') OR enviada_en IS NOT NULL) AND (estado <> 'leida' OR leida_en IS NOT NULL))"
            );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS movimientos_inventario_inmutable ON movimientos_inventario');
        Schema::dropIfExists('notificaciones_usuarios');
        Schema::dropIfExists('notificaciones');
        Schema::dropIfExists('accesos_historial_logs');
        Schema::dropIfExists('auditoria_operaciones');
        DB::unprepared('DROP FUNCTION IF EXISTS impedir_modificacion_registro_inmutable()');
    }
};
