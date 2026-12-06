<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_imagen', function (Blueprint $table): void {
            $table->timestampTz('recibida_en')->nullable();
            $table->foreignId('recibida_por_personal_id')->nullable();
            $table->foreign(['recibida_por_personal_id', 'hospital_id'], 'ordenes_imagen_recibida_personal_fk')
                ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ordenes_imagen', function (Blueprint $table): void {
            $table->dropForeign('ordenes_imagen_recibida_personal_fk');
            $table->dropColumn(['recibida_en', 'recibida_por_personal_id']);
        });
    }
};
