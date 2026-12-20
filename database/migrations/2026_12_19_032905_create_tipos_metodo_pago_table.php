<?php

use App\Models\TipoMetodoPago;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tipos_metodo_pago', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nombre', 120);
            $table->string('moneda', 3)->default('USD');
            $table->boolean('referencia_requerida')->default(true);
            $table->boolean('activo')->default(true);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });

        self::sembrarPredeterminados();
        self::registrarTiposExistentes();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tipos_metodo_pago');
    }

    /**
     * Carga la configuración por defecto de moneda y referencia por tipo.
     */
    private static function sembrarPredeterminados(): void
    {
        foreach (TipoMetodoPago::predeterminados() as $tipo) {
            DB::table('tipos_metodo_pago')->insert([
                ...$tipo,
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Incorpora tipos personalizados que ya existían en los métodos de pago.
     */
    private static function registrarTiposExistentes(): void
    {
        if (! Schema::hasTable('metodos_pago')) {
            return;
        }

        $codigosExistentes = DB::table('metodos_pago')
            ->distinct()
            ->pluck('tipo');

        $registrados = DB::table('tipos_metodo_pago')
            ->pluck('codigo')
            ->all();

        foreach ($codigosExistentes->diff($registrados) as $codigo) {
            if (! is_string($codigo) || trim($codigo) === '') {
                continue;
            }

            $metodo = DB::table('metodos_pago')
                ->where('tipo', $codigo)
                ->orderByDesc('es_empresa')
                ->orderBy('id')
                ->first(['moneda', 'referencia_requerida']);

            DB::table('tipos_metodo_pago')->insert([
                'codigo' => $codigo,
                'nombre' => ucfirst(str_replace('_', ' ', $codigo)),
                'moneda' => $metodo?->moneda ?? 'USD',
                'referencia_requerida' => (bool) ($metodo?->referencia_requerida ?? true),
                'activo' => true,
                'orden' => 100,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
