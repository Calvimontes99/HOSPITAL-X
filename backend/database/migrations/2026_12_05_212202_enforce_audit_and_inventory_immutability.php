<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE auditoria_operaciones DROP CONSTRAINT IF EXISTS auditoria_operaciones_actor_user_id_foreign');
        DB::statement('ALTER TABLE auditoria_operaciones DROP CONSTRAINT IF EXISTS auditoria_actor_user_fk');
        DB::statement(
            'ALTER TABLE auditoria_operaciones ADD CONSTRAINT auditoria_actor_user_fk FOREIGN KEY (actor_user_id) REFERENCES users (id) ON DELETE RESTRICT'
        );

        DB::unprepared('DROP TRIGGER IF EXISTS auditoria_operaciones_inmutable ON auditoria_operaciones');
        DB::unprepared('DROP TRIGGER IF EXISTS movimientos_inventario_inmutable ON movimientos_inventario');
        DB::unprepared('DROP FUNCTION IF EXISTS impedir_modificacion_auditoria()');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION impedir_modificacion_registro_inmutable() RETURNS trigger AS $$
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
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS movimientos_inventario_inmutable ON movimientos_inventario');
    }
};
