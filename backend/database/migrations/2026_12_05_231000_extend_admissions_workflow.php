<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('episodios_clinicos', function (Blueprint $table): void {
            $table->string('idempotency_key', 100)->nullable();
        });
        DB::statement(
            'CREATE UNIQUE INDEX episodios_hospital_idempotency_unique '.
            'ON episodios_clinicos (hospital_id, idempotency_key) '.
            'WHERE idempotency_key IS NOT NULL'
        );

        Schema::table('citas', function (Blueprint $table): void {
            $table->string('motivo_cancelacion', 500)->nullable();
        });

        Schema::table('turnos_llamados', function (Blueprint $table): void {
            $table->foreignId('consultorio_id')->nullable();
        });
        DB::statement(
            'ALTER TABLE turnos_llamados '.
            'ADD CONSTRAINT turnos_llamados_consultorio_hospital_fk '.
            'FOREIGN KEY (consultorio_id, hospital_id) '.
            'REFERENCES consultorios (id, hospital_id) ON DELETE RESTRICT'
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE turnos_llamados '.
            'DROP CONSTRAINT IF EXISTS turnos_llamados_consultorio_hospital_fk'
        );
        Schema::table('turnos_llamados', function (Blueprint $table): void {
            $table->dropColumn('consultorio_id');
        });

        Schema::table('citas', function (Blueprint $table): void {
            $table->dropColumn('motivo_cancelacion');
        });

        DB::statement('DROP INDEX IF EXISTS episodios_hospital_idempotency_unique');
        Schema::table('episodios_clinicos', function (Blueprint $table): void {
            $table->dropColumn('idempotency_key');
        });
    }
};
