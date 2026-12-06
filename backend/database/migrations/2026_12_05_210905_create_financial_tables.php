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
        Schema::create('convenios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->string('codigo', 40);
            $table->string('nombre');
            $table->string('financiador');
            $table->string('numero_contrato')->nullable();
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->enum('estado', ['activo', 'inactivo', 'vencido'])->default('activo');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo']);
            $table->unique(['id', 'hospital_id'], 'convenios_id_hospital_unique');
            $table->index(['hospital_id', 'estado', 'vigente_desde', 'vigente_hasta']);
        });
        DB::statement(
            'ALTER TABLE convenios ADD CONSTRAINT convenios_vigencia_check CHECK (vigente_hasta IS NULL OR vigente_hasta >= vigente_desde)'
        );

        Schema::create('servicios_tarifas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('servicio_hospitalario_id')->nullable();
            $table->foreignId('estudio_id')->nullable()->constrained('catalogo_estudios')->restrictOnDelete();
            $table->string('codigo_tarifa', 50);
            $table->string('descripcion');
            $table->decimal('precio', 14, 2);
            $table->char('moneda', 3)->default('BOB');
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo_tarifa']);
            $table->unique(['id', 'hospital_id'], 'servicios_tarifas_id_hospital_unique');
            $table->foreign(['servicio_hospitalario_id', 'hospital_id'], 'tarifas_servicio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_hospitalarios')->restrictOnDelete();
            $table->index(['hospital_id', 'vigente_desde', 'vigente_hasta', 'activa']);
        });
        DB::statement(
            'ALTER TABLE servicios_tarifas ADD CONSTRAINT servicios_tarifas_concepto_check CHECK ((servicio_hospitalario_id IS NOT NULL) <> (estudio_id IS NOT NULL))'
        );
        DB::statement(
            'ALTER TABLE servicios_tarifas ADD CONSTRAINT servicios_tarifas_valores_check CHECK (precio >= 0 AND (vigente_hasta IS NULL OR vigente_hasta >= vigente_desde))'
        );

        Schema::create('facturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_clinico_id')->nullable();
            $table->foreignId('convenio_id')->nullable();
            $table->foreignId('emitida_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('numero_factura', 60);
            $table->enum('estado', ['borrador', 'emitida', 'parcialmente_pagada', 'pagada', 'anulada'])->default('borrador');
            $table->char('moneda', 3)->default('BOB');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('descuento_total', 14, 2)->default(0);
            $table->decimal('impuesto_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->timestampTz('emitida_en')->nullable();
            $table->timestampTz('anulada_en')->nullable();
            $table->text('motivo_anulacion')->nullable();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'numero_factura']);
            $table->unique(['id', 'hospital_id'], 'facturas_id_hospital_unique');
            $table->foreign(['episodio_clinico_id', 'hospital_id', 'paciente_id'], 'facturas_episodio_paciente_hospital_fk')
                ->references(['id', 'hospital_id', 'paciente_id'])->on('episodios_clinicos')->restrictOnDelete();
            $table->foreign(['convenio_id', 'hospital_id'], 'facturas_convenio_hospital_fk')
                ->references(['id', 'hospital_id'])->on('convenios')->restrictOnDelete();
            $table->index(['hospital_id', 'paciente_id', 'created_at']);
            $table->index(['hospital_id', 'estado', 'emitida_en']);
        });
        DB::statement(
            "ALTER TABLE facturas ADD CONSTRAINT facturas_estado_fechas_check CHECK ((estado = 'borrador' AND emitida_en IS NULL AND anulada_en IS NULL) OR (estado IN ('emitida', 'parcialmente_pagada', 'pagada') AND emitida_en IS NOT NULL AND anulada_en IS NULL) OR (estado = 'anulada' AND emitida_en IS NOT NULL AND anulada_en IS NOT NULL))"
        );
        DB::statement(
            'ALTER TABLE facturas ADD CONSTRAINT facturas_importes_check CHECK (subtotal >= 0 AND descuento_total >= 0 AND impuesto_total >= 0 AND total >= 0 AND descuento_total <= subtotal)'
        );

        Schema::create('factura_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('factura_id');
            $table->foreignId('servicio_tarifa_id')->nullable();
            $table->foreignId('orden_medica_item_id')->nullable();
            $table->string('descripcion');
            $table->decimal('cantidad', 14, 3);
            $table->decimal('precio_unitario', 14, 2);
            $table->decimal('descuento', 14, 2)->default(0);
            $table->decimal('impuesto', 14, 2)->default(0);
            $table->enum('estado', ['activo', 'anulado'])->default('activo');
            $table->timestampsTz();
            $table->foreign(['factura_id', 'hospital_id'], 'factura_items_factura_hospital_fk')
                ->references(['id', 'hospital_id'])->on('facturas')->restrictOnDelete();
            $table->foreign(['servicio_tarifa_id', 'hospital_id'], 'factura_items_tarifa_hospital_fk')
                ->references(['id', 'hospital_id'])->on('servicios_tarifas')->restrictOnDelete();
            $table->foreign(['orden_medica_item_id', 'hospital_id'], 'factura_items_orden_item_hospital_fk')
                ->references(['id', 'hospital_id'])->on('ordenes_medicas_items')->restrictOnDelete();
            $table->index(['hospital_id', 'factura_id', 'estado']);
        });
        DB::statement(
            'ALTER TABLE factura_items ADD CONSTRAINT factura_items_importes_check CHECK (cantidad > 0 AND precio_unitario >= 0 AND descuento >= 0 AND impuesto >= 0 AND descuento <= cantidad * precio_unitario)'
        );
        DB::statement(
            "ALTER TABLE factura_items ADD CONSTRAINT factura_items_origen_check CHECK (estado = 'anulado' OR servicio_tarifa_id IS NOT NULL OR orden_medica_item_id IS NOT NULL)"
        );
        DB::statement(
            "CREATE UNIQUE INDEX factura_items_orden_activa_unique ON factura_items (hospital_id, orden_medica_item_id) WHERE orden_medica_item_id IS NOT NULL AND estado = 'activo'"
        );

        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('factura_id');
            $table->foreignId('recibido_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('metodo', ['efectivo', 'tarjeta', 'transferencia', 'seguro', 'otro']);
            $table->enum('estado', ['pendiente', 'confirmado', 'reembolsado', 'anulado'])->default('pendiente');
            $table->decimal('monto', 14, 2);
            $table->char('moneda', 3)->default('BOB');
            $table->string('referencia', 120)->nullable();
            $table->timestampTz('confirmado_en')->nullable();
            $table->timestampTz('reembolsado_en')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'hospital_id'], 'pagos_id_hospital_unique');
            $table->foreign(['factura_id', 'hospital_id'], 'pagos_factura_hospital_fk')
                ->references(['id', 'hospital_id'])->on('facturas')->restrictOnDelete();
            $table->index(['hospital_id', 'factura_id', 'estado']);
        });
        DB::statement(
            "ALTER TABLE pagos ADD CONSTRAINT pagos_estado_fechas_check CHECK (monto > 0 AND ((estado = 'confirmado' AND confirmado_en IS NOT NULL AND reembolsado_en IS NULL) OR (estado = 'reembolsado' AND confirmado_en IS NOT NULL AND reembolsado_en IS NOT NULL) OR (estado IN ('pendiente', 'anulado') AND reembolsado_en IS NULL)))"
        );

        Schema::create('cajas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->string('codigo', 30);
            $table->string('nombre');
            $table->enum('estado', ['activa', 'inactiva'])->default('activa');
            $table->timestampsTz();
            $table->unique(['hospital_id', 'codigo']);
            $table->unique(['id', 'hospital_id'], 'cajas_id_hospital_unique');
        });

        Schema::create('movimientos_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('caja_id');
            $table->foreignId('pago_id')->nullable()->unique();
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('tipo', ['ingreso', 'egreso', 'apertura', 'cierre', 'ajuste']);
            $table->decimal('monto', 14, 2);
            $table->char('moneda', 3)->default('BOB');
            $table->string('llave_idempotencia', 100);
            $table->string('descripcion')->nullable();
            $table->timestampTz('ocurrido_en')->useCurrent();
            $table->timestampsTz();
            $table->unique(['hospital_id', 'llave_idempotencia']);
            $table->foreign(['caja_id', 'hospital_id'], 'movimientos_caja_caja_hospital_fk')
                ->references(['id', 'hospital_id'])->on('cajas')->restrictOnDelete();
            $table->foreign(['pago_id', 'hospital_id'], 'movimientos_caja_pago_hospital_fk')
                ->references(['id', 'hospital_id'])->on('pagos')->restrictOnDelete();
            $table->index(['hospital_id', 'caja_id', 'ocurrido_en']);
        });
        DB::statement(
            "ALTER TABLE movimientos_caja ADD CONSTRAINT movimientos_caja_importe_check CHECK ((tipo IN ('apertura', 'cierre') AND monto >= 0) OR (tipo NOT IN ('apertura', 'cierre') AND monto > 0))"
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('movimientos_caja');
        Schema::dropIfExists('cajas');
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('factura_items');
        Schema::dropIfExists('facturas');
        Schema::dropIfExists('servicios_tarifas');
        Schema::dropIfExists('convenios');
    }
};
