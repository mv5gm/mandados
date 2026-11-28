<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Upgrades databases created before trips were split from orders:
     * renames the batch table to "viajes" and moves the driver from
     * "pedidos" to the trip, so several orders can share one trip.
     */
    public function up(): void
    {
        if (Schema::hasTable('lotes_pedidos') && ! Schema::hasTable('viajes')) {
            Schema::rename('lotes_pedidos', 'viajes');
        }

        if (! Schema::hasTable('pedidos')) {
            return;
        }

        if (Schema::hasColumn('pedidos', 'lote_id') && ! Schema::hasColumn('pedidos', 'viaje_id')) {
            Schema::table('pedidos', function (Blueprint $table): void {
                $table->renameColumn('lote_id', 'viaje_id');
            });
        }

        if (Schema::hasColumn('pedidos', 'conductor_id')) {
            Schema::table('pedidos', function (Blueprint $table): void {
                $table->dropForeign(['conductor_id']);
                $table->dropColumn('conductor_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('pedidos') && ! Schema::hasColumn('pedidos', 'conductor_id')) {
            Schema::table('pedidos', function (Blueprint $table): void {
                $table->foreignId('conductor_id')->nullable()->after('cliente_id')
                    ->constrained('conductores')->nullOnDelete();
            });
        }

        if (Schema::hasColumn('pedidos', 'viaje_id') && ! Schema::hasColumn('pedidos', 'lote_id')) {
            Schema::table('pedidos', function (Blueprint $table): void {
                $table->renameColumn('viaje_id', 'lote_id');
            });
        }

        if (Schema::hasTable('viajes') && ! Schema::hasTable('lotes_pedidos')) {
            Schema::rename('viajes', 'lotes_pedidos');
        }
    }
};
