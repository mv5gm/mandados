<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('otros_ingresos', function (Blueprint $table) {
            $table->id();
            $table->date('fecha')->index();
            $table->string('concepto', 150);
            $table->decimal('monto', 14, 2);
            $table->string('moneda', 3)->default('USD');
            $table->decimal('tasa', 18, 4)->nullable();
            $table->decimal('monto_usd', 12, 2);
            $table->string('referencia', 60)->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('otros_ingresos');
    }
};
