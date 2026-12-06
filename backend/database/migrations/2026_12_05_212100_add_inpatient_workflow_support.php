<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('habitaciones', function (Blueprint $table): void {
            $table->string('edificio', 100)->nullable();
            $table->string('piso', 20)->nullable();
            $table->foreignId('servicio_hospitalario_id')->nullable();
            $table->foreign(['servicio_hospitalario_id', 'hospital_id'], 'habitaciones_servicio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
        });

        Schema::table('ingresos_hospitalarios', function (Blueprint $table): void {
            $table->foreignId('solicitado_por_medico_id')->nullable();
            $table->text('indicacion')->nullable();
            $table->text('motivo_decision')->nullable();
            $table->foreign(['solicitado_por_medico_id', 'hospital_id'], 'ingresos_medico_solicitante_hospital_fk')
                ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
        });

        Schema::table('hospitalizaciones', function (Blueprint $table): void {
            $table->foreignId('servicio_hospitalario_id')->nullable();
            $table->foreignId('admitido_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreign(['servicio_hospitalario_id', 'hospital_id'], 'hospitalizaciones_servicio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
        });

        Schema::table('traslados_hospitalarios', function (Blueprint $table): void {
            $table->timestampTz('aceptado_en')->nullable();
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX ingresos_hospitalarios_pending_episode_unique
            ON ingresos_hospitalarios (hospital_id, episodio_clinico_id)
            WHERE estado = 'solicitado'
        SQL);
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX traslados_hospitalarios_pending_destination_unique
            ON traslados_hospitalarios (hospital_id, cama_destino_id)
            WHERE estado IN ('solicitado', 'aceptado')
        SQL);
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX traslados_hospitalarios_pending_stay_unique
            ON traslados_hospitalarios (hospital_id, hospitalizacion_id)
            WHERE estado IN ('solicitado', 'aceptado')
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE camas
            ADD CONSTRAINT camas_estado_inpatient_check
            CHECK (estado IN ('disponible', 'reservada', 'bloqueada', 'mantenimiento'))
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE habitaciones
            ADD CONSTRAINT habitaciones_estado_inpatient_check
            CHECK (
                estado IN ('activa', 'inactiva', 'mantenimiento')
                AND tipo IN ('general', 'aislamiento', 'uci', 'emergencia', 'otro')
            )
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE traslados_hospitalarios
            ADD CONSTRAINT traslados_aceptacion_inpatient_check CHECK (
                (estado = 'solicitado' AND aceptado_por_user_id IS NULL AND aceptado_en IS NULL)
                OR
                (estado IN ('aceptado', 'completado') AND aceptado_por_user_id IS NOT NULL AND aceptado_en IS NOT NULL)
                OR
                (estado = 'cancelado')
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE traslados_hospitalarios DROP CONSTRAINT traslados_aceptacion_inpatient_check');
        DB::statement('ALTER TABLE habitaciones DROP CONSTRAINT habitaciones_estado_inpatient_check');
        DB::statement('ALTER TABLE camas DROP CONSTRAINT camas_estado_inpatient_check');
        DB::statement('DROP INDEX IF EXISTS traslados_hospitalarios_pending_stay_unique');
        DB::statement('DROP INDEX IF EXISTS traslados_hospitalarios_pending_destination_unique');
        DB::statement('DROP INDEX IF EXISTS ingresos_hospitalarios_pending_episode_unique');

        Schema::table('traslados_hospitalarios', function (Blueprint $table): void {
            $table->dropColumn('aceptado_en');
        });
        Schema::table('hospitalizaciones', function (Blueprint $table): void {
            $table->dropForeign('hospitalizaciones_servicio_hospital_fk');
            $table->dropConstrainedForeignId('admitido_por_user_id');
            $table->dropColumn('servicio_hospitalario_id');
        });
        Schema::table('ingresos_hospitalarios', function (Blueprint $table): void {
            $table->dropForeign('ingresos_medico_solicitante_hospital_fk');
            $table->dropColumn(['solicitado_por_medico_id', 'indicacion', 'motivo_decision']);
        });
        Schema::table('habitaciones', function (Blueprint $table): void {
            $table->dropForeign('habitaciones_servicio_hospital_fk');
            $table->dropColumn(['edificio', 'piso', 'servicio_hospitalario_id']);
        });
    }
};
