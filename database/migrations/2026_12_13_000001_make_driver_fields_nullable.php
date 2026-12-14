<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El registro desde la app solo pide dirección (que se guarda en
     * direcciones_clientes), teléfono y datos del vehículo. El año del vehículo
     * y el contacto de emergencia ya no se solicitan al conductor.
     */
    public function up(): void
    {
        Schema::table('conductores', function (Blueprint $table) {
            $table->text('direccion')->nullable()->change();
            $table->string('telefono_contacto_emergencia', 30)->nullable()->change();
            $table->unsignedSmallInteger('anio')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conductores', function (Blueprint $table) {
            $table->text('direccion')->nullable(false)->change();
            $table->string('telefono_contacto_emergencia', 30)->nullable(false)->change();
            $table->unsignedSmallInteger('anio')->nullable(false)->change();
        });
    }
};
