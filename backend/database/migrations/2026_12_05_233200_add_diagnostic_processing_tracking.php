<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('muestras_laboratorio', function (Blueprint $table): void {
            $table->timestampTz('procesada_en')->nullable();
            $table->foreignId('procesada_por_personal_id')->nullable();
            $table->foreign(['procesada_por_personal_id', 'hospital_id'], 'muestras_procesada_personal_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
        });

        Schema::table('ordenes_imagen', function (Blueprint $table): void {
            $table->foreignId('completada_por_personal_id')->nullable();
            $table->foreign(['completada_por_personal_id', 'hospital_id'], 'ordenes_imagen_completada_personal_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ordenes_imagen', function (Blueprint $table): void {
            $table->dropForeign('ordenes_imagen_completada_personal_fk');
            $table->dropColumn('completada_por_personal_id');
        });

        Schema::table('muestras_laboratorio', function (Blueprint $table): void {
            $table->dropForeign('muestras_procesada_personal_fk');
            $table->dropColumn(['procesada_en', 'procesada_por_personal_id']);
        });
    }
};
