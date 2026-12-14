<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Datos gráficos y legales del registro: foto de la cédula, firma digital
     * y constancia de aceptación de los términos y condiciones.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('cedula_foto')->nullable()->after('cedula');
            $table->string('firma')->nullable()->after('cedula_foto');
            $table->timestamp('terminos_aceptados_el')->nullable()->after('firma');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['cedula_foto', 'firma', 'terminos_aceptados_el']);
        });
    }
};
