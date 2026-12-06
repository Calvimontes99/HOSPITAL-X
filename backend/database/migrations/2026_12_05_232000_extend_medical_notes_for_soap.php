<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE evoluciones_medicas ALTER COLUMN contenido DROP NOT NULL');
        DB::statement('ALTER TABLE evoluciones_medicas ADD COLUMN soap_subjetivo text NULL');
        DB::statement('ALTER TABLE evoluciones_medicas ADD COLUMN soap_objetivo text NULL');
        DB::statement('ALTER TABLE evoluciones_medicas ADD COLUMN soap_evaluacion text NULL');
        DB::statement('ALTER TABLE evoluciones_medicas ADD COLUMN soap_plan text NULL');
        DB::statement('ALTER TABLE evoluciones_medicas ADD COLUMN motivo_enmienda text NULL');

        DB::statement(<<<'SQL'
            ALTER TABLE evoluciones_medicas
            ADD CONSTRAINT evoluciones_soap_completo_check CHECK (
                (soap_subjetivo IS NULL AND soap_objetivo IS NULL AND soap_evaluacion IS NULL AND soap_plan IS NULL)
                OR
                (soap_subjetivo IS NOT NULL AND soap_objetivo IS NOT NULL AND soap_evaluacion IS NOT NULL AND soap_plan IS NOT NULL)
            )
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE evoluciones_medicas
            ADD CONSTRAINT evoluciones_enmienda_origen_check CHECK (
                (estado = 'enmienda') = (enmienda_de_id IS NOT NULL)
            )
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE evoluciones_medicas
            ADD CONSTRAINT evoluciones_enmienda_motivo_check CHECK (
                (estado = 'enmienda') = (motivo_enmienda IS NOT NULL)
            )
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE evoluciones_medicas
            ADD CONSTRAINT evoluciones_contenido_soap_check CHECK (
                contenido IS NOT NULL
                OR (
                    soap_subjetivo IS NOT NULL
                    AND soap_objetivo IS NOT NULL
                    AND soap_evaluacion IS NOT NULL
                    AND soap_plan IS NOT NULL
                )
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION impedir_modificacion_evolucion_firmada() RETURNS trigger AS $$
            BEGIN
                IF OLD.estado IN ('firmada', 'enmienda') THEN
                    RAISE EXCEPTION 'Las notas clínicas firmadas solo se corrigen mediante una adenda';
                END IF;

                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER evoluciones_firmadas_inmutables
            BEFORE UPDATE OR DELETE ON evoluciones_medicas
            FOR EACH ROW EXECUTE FUNCTION impedir_modificacion_evolucion_firmada()
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS evoluciones_firmadas_inmutables ON evoluciones_medicas');
        DB::unprepared('DROP FUNCTION IF EXISTS impedir_modificacion_evolucion_firmada()');

        DB::statement(<<<'SQL'
            UPDATE evoluciones_medicas
            SET contenido = concat(
                'S: ', coalesce(soap_subjetivo, ''), E'\n',
                'O: ', coalesce(soap_objetivo, ''), E'\n',
                'A: ', coalesce(soap_evaluacion, ''), E'\n',
                'P: ', coalesce(soap_plan, '')
            )
            WHERE contenido IS NULL
        SQL);
        DB::statement('ALTER TABLE evoluciones_medicas ALTER COLUMN contenido SET NOT NULL');
        DB::statement('ALTER TABLE evoluciones_medicas DROP CONSTRAINT evoluciones_contenido_soap_check');
        DB::statement('ALTER TABLE evoluciones_medicas DROP CONSTRAINT evoluciones_enmienda_motivo_check');
        DB::statement('ALTER TABLE evoluciones_medicas DROP CONSTRAINT evoluciones_enmienda_origen_check');
        DB::statement('ALTER TABLE evoluciones_medicas DROP CONSTRAINT evoluciones_soap_completo_check');
        DB::statement('ALTER TABLE evoluciones_medicas DROP COLUMN motivo_enmienda');
        DB::statement('ALTER TABLE evoluciones_medicas DROP COLUMN soap_plan');
        DB::statement('ALTER TABLE evoluciones_medicas DROP COLUMN soap_evaluacion');
        DB::statement('ALTER TABLE evoluciones_medicas DROP COLUMN soap_objetivo');
        DB::statement('ALTER TABLE evoluciones_medicas DROP COLUMN soap_subjetivo');
    }
};
