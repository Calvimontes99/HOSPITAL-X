<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_laboratorio', function (Blueprint $table): void {
            $table->timestampTz('recibida_en')->nullable();
            $table->foreignId('recibida_por_personal_id')->nullable();
            $table->foreign(['recibida_por_personal_id', 'hospital_id'], 'ordenes_lab_recibida_personal_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
        });

        Schema::table('muestras_laboratorio', function (Blueprint $table): void {
            $table->foreignId('recibida_por_personal_id')->nullable();
            $table->foreignId('rechazada_por_personal_id')->nullable();
            $table->timestampTz('rechazada_en')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->foreign(['recibida_por_personal_id', 'hospital_id'], 'muestras_recibida_personal_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
            $table->foreign(['rechazada_por_personal_id', 'hospital_id'], 'muestras_rechazada_personal_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX muestras_idempotency_unique
            ON muestras_laboratorio (hospital_id, orden_laboratorio_id, idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE muestras_laboratorio
            ADD CONSTRAINT muestras_rechazo_diagnostic_check CHECK (
                (estado = 'rechazada' AND motivo_rechazo IS NOT NULL AND rechazada_por_personal_id IS NOT NULL AND rechazada_en IS NOT NULL)
                OR
                (estado <> 'rechazada' AND rechazada_por_personal_id IS NULL AND rechazada_en IS NULL)
            )
        SQL);

        Schema::table('resultados_laboratorio', function (Blueprint $table): void {
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('enmienda_de_id')->nullable();
            $table->text('motivo_enmienda')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->unique(['id', 'hospital_id'], 'resultados_lab_id_hospital_unique');
            $table->unique(
                ['id', 'hospital_id', 'orden_laboratorio_id', 'muestra_id'],
                'resultados_lab_version_parent_unique',
            );
            $table->foreign(
                ['enmienda_de_id', 'hospital_id', 'orden_laboratorio_id', 'muestra_id'],
                'resultados_lab_amended_version_fk',
            )->references(['id', 'hospital_id', 'orden_laboratorio_id', 'muestra_id'])
                ->on('resultados_laboratorio')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX resultados_lab_analyte_version_unique
            ON resultados_laboratorio (hospital_id, orden_laboratorio_id, muestra_id, analito, version)
        SQL);
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX resultados_lab_idempotency_unique
            ON resultados_laboratorio (hospital_id, orden_laboratorio_id, idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE resultados_laboratorio
            ADD CONSTRAINT resultados_lab_version_check CHECK (
                version > 0
                AND (
                    (version = 1 AND enmienda_de_id IS NULL AND motivo_enmienda IS NULL)
                    OR
                    (version > 1 AND enmienda_de_id IS NOT NULL AND motivo_enmienda IS NOT NULL)
                )
            )
        SQL);

        Schema::table('ordenes_imagen', function (Blueprint $table): void {
            $table->string('region_anatomica', 120)->nullable();
            $table->string('pacs_study_uid', 64)->nullable()->unique('ordenes_imagen_pacs_uid_unique');
            $table->foreignId('programada_por_personal_id')->nullable();
            $table->foreignId('realizada_por_personal_id')->nullable();
            $table->foreign(['programada_por_personal_id', 'hospital_id'], 'ordenes_imagen_programada_personal_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
            $table->foreign(['realizada_por_personal_id', 'hospital_id'], 'ordenes_imagen_realizada_personal_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
        });

        Schema::table('resultados_imagen', function (Blueprint $table): void {
            $table->dropUnique('resultados_imagen_orden_imagen_id_unique');
            $table->foreignId('redactado_por_personal_id')->nullable();
            $table->foreignId('firmado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('enmienda_de_id')->nullable();
            $table->text('motivo_enmienda')->nullable();
            $table->unique(['id', 'hospital_id'], 'resultados_imagen_id_hospital_unique');
            $table->unique(
                ['id', 'hospital_id', 'orden_imagen_id'],
                'resultados_imagen_version_parent_unique',
            );
            $table->foreign(['redactado_por_personal_id', 'hospital_id'], 'resultados_imagen_redactor_personal_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
            $table->foreign(['enmienda_de_id', 'hospital_id', 'orden_imagen_id'], 'resultados_imagen_amended_version_fk')
                ->references(['id', 'hospital_id', 'orden_imagen_id'])
                ->on('resultados_imagen')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX resultados_imagen_version_unique
            ON resultados_imagen (hospital_id, orden_imagen_id, version)
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE resultados_imagen
            ADD CONSTRAINT resultados_imagen_version_check CHECK (
                version > 0
                AND (
                    (version = 1 AND enmienda_de_id IS NULL AND motivo_enmienda IS NULL)
                    OR
                    (version > 1 AND enmienda_de_id IS NOT NULL AND motivo_enmienda IS NOT NULL)
                )
            )
        SQL);

        Schema::table('archivos_medicos', function (Blueprint $table): void {
            $table->foreignId('orden_medica_item_id')->nullable();
            $table->foreignId('resultado_laboratorio_id')->nullable();
            $table->foreignId('resultado_imagen_id')->nullable();
            $table->foreign(['orden_medica_item_id', 'hospital_id'], 'archivos_orden_item_hospital_fk')
                ->references(['id', 'hospital_id'])->on('ordenes_medicas_items')->restrictOnDelete();
            $table->foreign(['resultado_laboratorio_id', 'hospital_id'], 'archivos_resultado_lab_hospital_fk')
                ->references(['id', 'hospital_id'])->on('resultados_laboratorio')->restrictOnDelete();
            $table->foreign(['resultado_imagen_id', 'hospital_id'], 'archivos_resultado_imagen_hospital_fk')
                ->references(['id', 'hospital_id'])->on('resultados_imagen')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE archivos_medicos
            ADD CONSTRAINT archivos_un_tipo_resultado_check CHECK (
                resultado_laboratorio_id IS NULL OR resultado_imagen_id IS NULL
            )
        SQL);
        DB::statement(<<<'SQL'
            CREATE INDEX archivos_diagnostic_order_item_idx
            ON archivos_medicos (hospital_id, orden_medica_item_id)
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION proteger_resultados_laboratorio_finalizados() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Los resultados de laboratorio no se eliminan; registre una enmienda trazable';
                END IF;

                IF OLD.estado IN ('verificado', 'enmendado') THEN
                    RAISE EXCEPTION 'Los resultados de laboratorio verificados son inmutables';
                END IF;

                IF OLD.estado = 'final' AND (
                    NEW.hospital_id IS DISTINCT FROM OLD.hospital_id
                    OR NEW.orden_laboratorio_id IS DISTINCT FROM OLD.orden_laboratorio_id
                    OR NEW.muestra_id IS DISTINCT FROM OLD.muestra_id
                    OR NEW.analito IS DISTINCT FROM OLD.analito
                    OR NEW.valor_numerico IS DISTINCT FROM OLD.valor_numerico
                    OR NEW.valor_textual IS DISTINCT FROM OLD.valor_textual
                    OR NEW.unidad IS DISTINCT FROM OLD.unidad
                    OR NEW.referencia IS DISTINCT FROM OLD.referencia
                    OR NEW.anormalidad IS DISTINCT FROM OLD.anormalidad
                    OR NEW.resultado_en IS DISTINCT FROM OLD.resultado_en
                    OR NEW.comentario IS DISTINCT FROM OLD.comentario
                    OR NEW.version IS DISTINCT FROM OLD.version
                    OR NEW.enmienda_de_id IS DISTINCT FROM OLD.enmienda_de_id
                    OR NEW.motivo_enmienda IS DISTINCT FROM OLD.motivo_enmienda
                    OR NEW.estado <> 'verificado'
                ) THEN
                    RAISE EXCEPTION 'Un resultado final solo puede verificarse; use una enmienda para corregirlo';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER resultados_laboratorio_finalizados_inmutables
            BEFORE UPDATE OR DELETE ON resultados_laboratorio
            FOR EACH ROW EXECUTE FUNCTION proteger_resultados_laboratorio_finalizados()
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION proteger_informes_imagen_firmados() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Los informes de imagen no se eliminan; registre una enmienda trazable';
                END IF;
                IF OLD.estado IN ('firmado', 'enmendado') THEN
                    RAISE EXCEPTION 'Los informes de imagen firmados son inmutables';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER resultados_imagen_firmados_inmutables
            BEFORE UPDATE OR DELETE ON resultados_imagen
            FOR EACH ROW EXECUTE FUNCTION proteger_informes_imagen_firmados()
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM resultados_imagen
                    GROUP BY hospital_id, orden_imagen_id
                    HAVING COUNT(*) > 1
                ) THEN
                    RAISE EXCEPTION 'No se puede revertir: existen versiones adicionales de informes de imagen';
                END IF;
            END;
            $$
        SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS resultados_imagen_firmados_inmutables ON resultados_imagen');
        DB::unprepared('DROP FUNCTION IF EXISTS proteger_informes_imagen_firmados()');
        DB::unprepared('DROP TRIGGER IF EXISTS resultados_laboratorio_finalizados_inmutables ON resultados_laboratorio');
        DB::unprepared('DROP FUNCTION IF EXISTS proteger_resultados_laboratorio_finalizados()');

        DB::statement('DROP INDEX IF EXISTS archivos_diagnostic_order_item_idx');
        DB::statement('ALTER TABLE archivos_medicos DROP CONSTRAINT IF EXISTS archivos_un_tipo_resultado_check');
        Schema::table('archivos_medicos', function (Blueprint $table): void {
            $table->dropForeign('archivos_resultado_imagen_hospital_fk');
            $table->dropForeign('archivos_resultado_lab_hospital_fk');
            $table->dropForeign('archivos_orden_item_hospital_fk');
            $table->dropColumn(['orden_medica_item_id', 'resultado_laboratorio_id', 'resultado_imagen_id']);
        });

        DB::statement('ALTER TABLE resultados_imagen DROP CONSTRAINT IF EXISTS resultados_imagen_version_check');
        DB::statement('DROP INDEX IF EXISTS resultados_imagen_version_unique');
        Schema::table('resultados_imagen', function (Blueprint $table): void {
            $table->dropForeign('resultados_imagen_amended_version_fk');
            $table->dropForeign('resultados_imagen_redactor_personal_fk');
            $table->dropUnique('resultados_imagen_id_hospital_unique');
            $table->dropUnique('resultados_imagen_version_parent_unique');
            $table->dropConstrainedForeignId('firmado_por_user_id');
            $table->dropColumn([
                'redactado_por_personal_id',
                'version',
                'enmienda_de_id',
                'motivo_enmienda',
            ]);
            $table->unique('orden_imagen_id');
        });

        Schema::table('ordenes_imagen', function (Blueprint $table): void {
            $table->dropForeign('ordenes_imagen_programada_personal_fk');
            $table->dropForeign('ordenes_imagen_realizada_personal_fk');
            $table->dropUnique('ordenes_imagen_pacs_uid_unique');
            $table->dropColumn([
                'region_anatomica',
                'pacs_study_uid',
                'programada_por_personal_id',
                'realizada_por_personal_id',
            ]);
        });

        DB::statement('ALTER TABLE resultados_laboratorio DROP CONSTRAINT IF EXISTS resultados_lab_version_check');
        DB::statement('DROP INDEX IF EXISTS resultados_lab_idempotency_unique');
        DB::statement('DROP INDEX IF EXISTS resultados_lab_analyte_version_unique');
        Schema::table('resultados_laboratorio', function (Blueprint $table): void {
            $table->dropForeign('resultados_lab_amended_version_fk');
            $table->dropUnique('resultados_lab_id_hospital_unique');
            $table->dropUnique('resultados_lab_version_parent_unique');
            $table->dropConstrainedForeignId('registrado_por_user_id');
            $table->dropColumn(['version', 'enmienda_de_id', 'motivo_enmienda', 'idempotency_key']);
        });

        DB::statement('DROP INDEX IF EXISTS muestras_idempotency_unique');
        DB::statement('ALTER TABLE muestras_laboratorio DROP CONSTRAINT IF EXISTS muestras_rechazo_diagnostic_check');
        Schema::table('muestras_laboratorio', function (Blueprint $table): void {
            $table->dropForeign('muestras_recibida_personal_fk');
            $table->dropForeign('muestras_rechazada_personal_fk');
            $table->dropColumn([
                'recibida_por_personal_id',
                'rechazada_por_personal_id',
                'rechazada_en',
                'idempotency_key',
            ]);
        });

        Schema::table('ordenes_laboratorio', function (Blueprint $table): void {
            $table->dropForeign('ordenes_lab_recibida_personal_fk');
            $table->dropColumn(['recibida_en', 'recibida_por_personal_id']);
        });
    }
};
