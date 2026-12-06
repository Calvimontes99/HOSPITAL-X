<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ingresos_hospitalarios', function (Blueprint $table): void {
            $table->foreignId('servicio_solicitado_id')->nullable();
            $table->foreign(['servicio_solicitado_id', 'hospital_id'], 'ingresos_servicio_solicitado_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
            $table->index(['hospital_id', 'servicio_solicitado_id', 'estado'], 'ingresos_servicio_estado_index');
        });
    }

    public function down(): void
    {
        Schema::table('ingresos_hospitalarios', function (Blueprint $table): void {
            $table->dropIndex('ingresos_servicio_estado_index');
            $table->dropForeign('ingresos_servicio_solicitado_hospital_fk');
            $table->dropColumn('servicio_solicitado_id');
        });
    }
};
