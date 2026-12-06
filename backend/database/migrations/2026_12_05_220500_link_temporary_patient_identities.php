<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pacientes_identificaciones_temporales', function ($table): void {
            $table->unsignedBigInteger('emergencia_ingreso_id')->nullable();
            $table->foreignId('resuelto_a_paciente_id')->nullable()
                ->constrained('pacientes')
                ->restrictOnDelete();
            $table->index('resuelto_a_paciente_id', 'pacientes_ident_temporal_resuelto_a_idx');
        });

        DB::statement(
            'UPDATE pacientes_identificaciones_temporales AS temporal '.
            'SET resuelto_a_paciente_id = COALESCE(paciente.fusionado_en_paciente_id, paciente.id) '.
            'FROM pacientes AS paciente '.
            "WHERE temporal.paciente_id = paciente.id AND temporal.estado = 'resuelta' ".
            'AND temporal.resuelto_a_paciente_id IS NULL'
        );
        DB::statement(
            'ALTER TABLE pacientes_identificaciones_temporales '.
            'ADD CONSTRAINT pacientes_ident_temporal_emergencia_sede_fk '.
            'FOREIGN KEY (emergencia_ingreso_id, hospital_id) '.
            'REFERENCES emergencias_ingresos (id, hospital_id) ON DELETE RESTRICT'
        );
        DB::statement(
            'CREATE UNIQUE INDEX pacientes_ident_temporal_emergencia_unique '.
            'ON pacientes_identificaciones_temporales (emergencia_ingreso_id) '.
            'WHERE emergencia_ingreso_id IS NOT NULL'
        );
        DB::statement(
            'ALTER TABLE pacientes_identificaciones_temporales '.
            'ADD CONSTRAINT pacientes_ident_temporal_resuelto_destino_check '.
            "CHECK (estado <> 'resuelta' OR resuelto_a_paciente_id IS NOT NULL)"
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE pacientes_identificaciones_temporales '.
            'DROP CONSTRAINT IF EXISTS pacientes_ident_temporal_resuelto_destino_check'
        );
        DB::statement('DROP INDEX IF EXISTS pacientes_ident_temporal_emergencia_unique');
        DB::statement(
            'ALTER TABLE pacientes_identificaciones_temporales '.
            'DROP CONSTRAINT IF EXISTS pacientes_ident_temporal_emergencia_sede_fk'
        );

        DB::statement('DROP INDEX IF EXISTS pacientes_ident_temporal_resuelto_a_idx');
        Schema::table('pacientes_identificaciones_temporales', function ($table): void {
            $table->dropConstrainedForeignId('resuelto_a_paciente_id');
            $table->dropColumn('emergencia_ingreso_id');
        });
    }
};
