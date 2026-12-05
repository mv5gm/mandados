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
        if (Schema::hasColumn('conductores', 'peso_maximo_kg')) {
            return;
        }

        Schema::table('conductores', function (Blueprint $table): void {
            $table->unsignedSmallInteger('peso_maximo_kg')
                ->default(30)
                ->after('placa');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('conductores', 'peso_maximo_kg')) {
            return;
        }

        Schema::table('conductores', function (Blueprint $table): void {
            $table->dropColumn('peso_maximo_kg');
        });
    }
};
