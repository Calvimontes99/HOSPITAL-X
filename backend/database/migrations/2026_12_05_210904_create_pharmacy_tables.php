<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
            Schema::create('categorias_medicamentos', function (Blueprint $table) {
            $table->id();
                $table->string('codigo', 40)->unique();
                $table->string('nombre');
                $table->boolean('activa')->default(true);
                $table->timestampsTz();
            });

            Schema::create('medicamentos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('categoria_medicamento_id')->nullable()->constrained('categorias_medicamentos')->restrictOnDelete();
                $table->string('codigo', 50)->unique();
                $table->string('nombre_generico');
                $table->string('nombre_comercial')->nullable();
                $table->string('principio_activo')->nullable();
                $table->boolean('controlado')->default(false);
                $table->boolean('activo')->default(true);
                $table->timestampsTz();
                $table->index(['categoria_medicamento_id', 'activo']);
            });

            Schema::create('presentaciones_medicamentos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('medicamento_id')->constrained('medicamentos')->restrictOnDelete();
                $table->string('forma_farmaceutica', 80);
                $table->string('concentracion', 80);
                $table->string('unidad_dispensacion', 40);
                $table->boolean('activa')->default(true);
                $table->timestampsTz();
                $table->unique(['medicamento_id', 'forma_farmaceutica', 'concentracion', 'unidad_dispensacion'], 'presentaciones_medicamento_detalle_unique');
                $table->unique(['id', 'medicamento_id'], 'presentaciones_id_medicamento_unique');
            });

            Schema::create('proveedores', function (Blueprint $table) {
                $table->id();
                $table->string('codigo_fiscal', 60)->nullable()->unique();
                $table->string('nombre_legal');
                $table->string('nombre_comercial')->nullable();
                $table->string('telefono', 40)->nullable();
                $table->string('correo')->nullable();
                $table->text('direccion')->nullable();
                $table->boolean('activo')->default(true);
                $table->timestampsTz();
            });

            Schema::create('compras', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
                $table->foreignId('solicitado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('numero_compra', 50);
                $table->enum('estado', ['borrador', 'ordenada', 'recepcion_parcial', 'recibida', 'cancelada'])->default('borrador');
                $table->date('fecha_orden')->nullable();
                $table->date('fecha_esperada')->nullable();
                $table->date('fecha_recepcion')->nullable();
                $table->char('moneda', 3)->default('BOB');
                $table->text('observaciones')->nullable();
                $table->timestampsTz();
                $table->unique(['hospital_id', 'numero_compra']);
                $table->unique(['id', 'hospital_id'], 'compras_id_hospital_unique');
                $table->index(['hospital_id', 'estado', 'fecha_orden']);
            });
            DB::statement(
                'ALTER TABLE compras ADD CONSTRAINT compras_fechas_check CHECK (fecha_esperada IS NULL OR fecha_orden IS NULL OR fecha_esperada >= fecha_orden)'
            );

            Schema::create('compra_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('compra_id');
                $table->foreignId('presentacion_medicamento_id')->constrained('presentaciones_medicamentos')->restrictOnDelete();
                $table->decimal('cantidad_ordenada', 14, 3);
                $table->decimal('cantidad_recibida', 14, 3)->default(0);
                $table->decimal('costo_unitario', 14, 4);
                $table->timestampsTz();
                $table->unique(['id', 'hospital_id'], 'compra_items_id_hospital_unique');
                $table->unique(['id', 'hospital_id', 'presentacion_medicamento_id'], 'compra_items_id_hospital_presentacion_unique');
                $table->foreign(['compra_id', 'hospital_id'], 'compra_items_compra_hospital_fk')
                    ->references(['id', 'hospital_id'])->on('compras')->restrictOnDelete();
                $table->index(['hospital_id', 'presentacion_medicamento_id']);
            });
            DB::statement(
                'ALTER TABLE compra_items ADD CONSTRAINT compra_items_cantidades_check CHECK (cantidad_ordenada > 0 AND cantidad_recibida >= 0 AND cantidad_recibida <= cantidad_ordenada AND costo_unitario >= 0)'
            );

            Schema::create('lotes_medicamentos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('presentacion_medicamento_id');
                $table->foreignId('compra_item_id')->nullable();
                $table->string('numero_lote', 80);
                $table->date('fecha_vencimiento');
                $table->enum('estado', ['disponible', 'bloqueado', 'vencido', 'agotado'])->default('disponible');
                $table->timestampsTz();
                $table->unique(['hospital_id', 'presentacion_medicamento_id', 'numero_lote']);
                $table->unique(['id', 'hospital_id'], 'lotes_id_hospital_unique');
                $table->unique(['id', 'hospital_id', 'presentacion_medicamento_id'], 'lotes_id_hospital_presentacion_unique');
                $table->foreign(['compra_item_id', 'hospital_id', 'presentacion_medicamento_id'], 'lotes_compra_item_hospital_fk')
                    ->references(['id', 'hospital_id', 'presentacion_medicamento_id'])->on('compra_items')->restrictOnDelete();
                $table->foreign(['presentacion_medicamento_id'], 'lotes_presentacion_fk')
                    ->references(['id'])->on('presentaciones_medicamentos')->restrictOnDelete();
                $table->index(['hospital_id', 'fecha_vencimiento', 'estado']);
            });

            Schema::create('recetas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('consulta_medica_id');
                $table->foreignId('medico_prescriptor_id');
                $table->enum('estado', ['borrador', 'firmada', 'parcialmente_dispensada', 'dispensada', 'cancelada'])->default('borrador');
                $table->timestampTz('emitida_en')->nullable();
                $table->timestampTz('firmada_en')->nullable();
                $table->text('indicaciones_generales')->nullable();
                $table->timestampsTz();
                $table->unique(['id', 'hospital_id'], 'recetas_id_hospital_unique');
                $table->foreign(['consulta_medica_id', 'hospital_id', 'medico_prescriptor_id'], 'recetas_consulta_medico_hospital_fk')
                    ->references(['id', 'hospital_id', 'medico_id'])->on('consultas_medicas')->restrictOnDelete();
                $table->foreign(['medico_prescriptor_id', 'hospital_id'], 'recetas_medico_hospital_fk')
                    ->references(['id', 'hospital_id'])->on('medicos')->restrictOnDelete();
                $table->index(['hospital_id', 'estado', 'created_at']);
            });
            DB::statement(
                "ALTER TABLE recetas ADD CONSTRAINT recetas_firma_check CHECK ((estado = 'borrador' AND firmada_en IS NULL) OR (estado <> 'borrador' AND firmada_en IS NOT NULL))"
            );

            Schema::create('receta_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('receta_id');
                $table->foreignId('presentacion_medicamento_id')->constrained('presentaciones_medicamentos')->restrictOnDelete();
                $table->decimal('dosis', 14, 4);
                $table->string('unidad_dosis', 40);
                $table->string('via_administracion', 80);
                $table->string('frecuencia', 120);
                $table->unsignedSmallInteger('duracion_dias')->nullable();
                $table->decimal('cantidad_prescrita', 14, 3);
                $table->string('indicaciones')->nullable();
                $table->timestampsTz();
                $table->unique(['id', 'hospital_id', 'receta_id'], 'receta_items_id_hospital_receta_unique');
                $table->unique(['id', 'hospital_id', 'presentacion_medicamento_id'], 'receta_items_id_hospital_presentacion_unique');
                $table->foreign(['receta_id', 'hospital_id'], 'receta_items_receta_hospital_fk')
                    ->references(['id', 'hospital_id'])->on('recetas')->restrictOnDelete();
                $table->index(['hospital_id', 'presentacion_medicamento_id']);
            });
            DB::statement(
                'ALTER TABLE receta_items ADD CONSTRAINT receta_items_cantidades_check CHECK (dosis > 0 AND cantidad_prescrita > 0 AND (duracion_dias IS NULL OR duracion_dias > 0))'
            );

            Schema::create('dispensaciones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('receta_id');
                $table->foreignId('dispensado_por_personal_id')->nullable();
                $table->enum('estado', ['iniciada', 'parcial', 'completada', 'cancelada'])->default('iniciada');
                $table->timestampTz('dispensada_en')->nullable();
                $table->text('observaciones')->nullable();
                $table->timestampsTz();
                $table->unique(['id', 'hospital_id', 'receta_id'], 'dispensaciones_id_hospital_receta_unique');
                $table->foreign(['receta_id', 'hospital_id'], 'dispensaciones_receta_hospital_fk')
                    ->references(['id', 'hospital_id'])->on('recetas')->restrictOnDelete();
                $table->foreign(['dispensado_por_personal_id', 'hospital_id'], 'dispensaciones_personal_hospital_fk')
                    ->references(['id', 'hospital_id'])->on('personal_hospitalario')->restrictOnDelete();
                $table->index(['hospital_id', 'receta_id', 'estado']);
            });

            Schema::create('dispensacion_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('dispensacion_id');
                $table->foreignId('receta_id');
                $table->foreignId('receta_item_id');
                $table->foreignId('presentacion_medicamento_id');
                $table->foreignId('lote_medicamento_id');
                $table->decimal('cantidad', 14, 3);
                $table->decimal('costo_unitario', 14, 4)->nullable();
                $table->timestampsTz();
                $table->unique(['id', 'hospital_id'], 'dispensacion_items_id_hospital_unique');
                $table->unique(['id', 'hospital_id', 'presentacion_medicamento_id'], 'dispensacion_items_id_hospital_presentacion_unique');
                $table->foreign(['dispensacion_id', 'hospital_id', 'receta_id'], 'dispensacion_items_dispensacion_receta_fk')
                    ->references(['id', 'hospital_id', 'receta_id'])->on('dispensaciones')->restrictOnDelete();
                $table->foreign(['receta_item_id', 'hospital_id', 'receta_id'], 'dispensacion_items_receta_item_fk')
                    ->references(['id', 'hospital_id', 'receta_id'])->on('receta_items')->restrictOnDelete();
                $table->foreign(['receta_item_id', 'hospital_id', 'presentacion_medicamento_id'], 'dispensacion_items_receta_presentacion_fk')
                    ->references(['id', 'hospital_id', 'presentacion_medicamento_id'])->on('receta_items')->restrictOnDelete();
                $table->foreign(['lote_medicamento_id', 'hospital_id', 'presentacion_medicamento_id'], 'dispensacion_items_lote_presentacion_fk')
                    ->references(['id', 'hospital_id', 'presentacion_medicamento_id'])->on('lotes_medicamentos')->restrictOnDelete();
                $table->index(['hospital_id', 'dispensacion_id']);
            });
            DB::statement(
                'ALTER TABLE dispensacion_items ADD CONSTRAINT dispensacion_items_cantidad_check CHECK (cantidad > 0 AND (costo_unitario IS NULL OR costo_unitario >= 0))'
            );

            Schema::create('movimientos_inventario', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('lote_medicamento_id');
                $table->foreignId('presentacion_medicamento_id');
                $table->foreignId('compra_item_id')->nullable();
                $table->foreignId('dispensacion_item_id')->nullable();
                $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->enum('tipo', ['recepcion', 'dispensacion', 'ajuste', 'devolucion', 'vencimiento']);
                $table->enum('direccion', ['entrada', 'salida']);
                $table->decimal('cantidad', 14, 3);
                $table->decimal('costo_unitario', 14, 4)->nullable();
                $table->string('referencia', 120)->nullable();
                $table->timestampTz('movido_en')->useCurrent();
                $table->timestampsTz();
                $table->foreign(['lote_medicamento_id', 'hospital_id', 'presentacion_medicamento_id'], 'movimientos_lote_hospital_fk')
                    ->references(['id', 'hospital_id', 'presentacion_medicamento_id'])->on('lotes_medicamentos')->restrictOnDelete();
                $table->foreign(['compra_item_id', 'hospital_id', 'presentacion_medicamento_id'], 'movimientos_compra_item_hospital_fk')
                    ->references(['id', 'hospital_id', 'presentacion_medicamento_id'])->on('compra_items')->restrictOnDelete();
                $table->foreign(['dispensacion_item_id', 'hospital_id', 'presentacion_medicamento_id'], 'movimientos_dispensacion_item_hospital_fk')
                    ->references(['id', 'hospital_id', 'presentacion_medicamento_id'])->on('dispensacion_items')->restrictOnDelete();
                $table->index(['hospital_id', 'lote_medicamento_id', 'movido_en']);
            });
            DB::statement(
                "ALTER TABLE movimientos_inventario ADD CONSTRAINT movimientos_inventario_fuente_check CHECK ((compra_item_id IS NOT NULL AND dispensacion_item_id IS NULL AND tipo = 'recepcion' AND direccion = 'entrada') OR (compra_item_id IS NULL AND dispensacion_item_id IS NOT NULL AND tipo = 'dispensacion' AND direccion = 'salida') OR (compra_item_id IS NULL AND dispensacion_item_id IS NULL AND tipo IN ('ajuste', 'devolucion', 'vencimiento')))"
            );
            DB::statement(
                'ALTER TABLE movimientos_inventario ADD CONSTRAINT movimientos_inventario_cantidad_check CHECK (cantidad > 0 AND (costo_unitario IS NULL OR costo_unitario >= 0))'
            );

            Schema::create('administraciones_medicamentos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
                $table->foreignId('registro_enfermeria_id');
                $table->foreignId('receta_id');
                $table->foreignId('receta_item_id');
                $table->foreignId('administrado_por_enfermero_id');
                $table->enum('estado', ['administrado', 'omitido', 'rechazado', 'suspendido'])->default('administrado');
                $table->decimal('dosis_administrada', 14, 4)->nullable();
                $table->string('unidad_dosis', 40);
                $table->timestampTz('administrado_en')->nullable();
                $table->string('motivo_omision')->nullable();
                $table->text('observaciones')->nullable();
                $table->timestampsTz();
                $table->foreign(['registro_enfermeria_id', 'hospital_id'], 'administraciones_registro_hospital_fk')
                    ->references(['id', 'hospital_id'])->on('registros_enfermeria')->restrictOnDelete();
                $table->foreign(['receta_id', 'hospital_id'], 'administraciones_receta_hospital_fk')
                    ->references(['id', 'hospital_id'])->on('recetas')->restrictOnDelete();
                $table->foreign(['receta_item_id', 'hospital_id', 'receta_id'], 'administraciones_receta_item_fk')
                    ->references(['id', 'hospital_id', 'receta_id'])->on('receta_items')->restrictOnDelete();
                $table->foreign(['administrado_por_enfermero_id', 'hospital_id'], 'administraciones_enfermero_hospital_fk')
                    ->references(['id', 'hospital_id'])->on('enfermeros')->restrictOnDelete();
                $table->index(['hospital_id', 'receta_item_id', 'administrado_en']);
            });
            DB::statement(
                "ALTER TABLE administraciones_medicamentos ADD CONSTRAINT administraciones_estado_check CHECK ((estado = 'administrado' AND administrado_en IS NOT NULL AND dosis_administrada > 0) OR (estado <> 'administrado' AND administrado_en IS NULL))"
            );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('administraciones_medicamentos');
        Schema::dropIfExists('movimientos_inventario');
        Schema::dropIfExists('dispensacion_items');
        Schema::dropIfExists('dispensaciones');
        Schema::dropIfExists('receta_items');
        Schema::dropIfExists('recetas');
        Schema::dropIfExists('lotes_medicamentos');
        Schema::dropIfExists('compra_items');
        Schema::dropIfExists('compras');
        Schema::dropIfExists('proveedores');
        Schema::dropIfExists('presentaciones_medicamentos');
        Schema::dropIfExists('medicamentos');
        Schema::dropIfExists('categorias_medicamentos');
    }
};
