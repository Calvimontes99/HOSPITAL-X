<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE camas DROP CONSTRAINT camas_estado_check');
    }

    public function down(): void
    {
        DB::statement("UPDATE camas SET estado = 'disponible' WHERE estado = 'reservada'");
        DB::statement(<<<'SQL'
            ALTER TABLE camas
            ADD CONSTRAINT camas_estado_check
            CHECK (estado IN ('disponible', 'bloqueada', 'mantenimiento'))
        SQL);
    }
};
