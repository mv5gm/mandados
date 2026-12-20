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
        Schema::table('tipos_metodo_pago', function (Blueprint $table) {
            $table->json('campos')->nullable()->after('referencia_requerida');
        });

        Schema::table('metodos_pago', function (Blueprint $table) {
            $table->string('tipo_cuenta', 30)->nullable()->after('cuenta');
        });

        $camposPorTipo = TipoMetodoPago::camposPorTipo();

        foreach (TipoMetodoPago::predeterminados() as $tipo) {
            $campos = json_encode($camposPorTipo[$tipo['codigo']] ?? []);

            $existente = DB::table('tipos_metodo_pago')
                ->where('codigo', $tipo['codigo'])
                ->first();

            if ($existente !== null) {
                DB::table('tipos_metodo_pago')
                    ->where('id', $existente->id)
                    ->update([
                        'nombre' => $tipo['nombre'],
                        'moneda' => $tipo['moneda'],
                        'referencia_requerida' => $tipo['referencia_requerida'],
                        'campos' => $campos,
                        'updated_at' => now(),
                    ]);

                continue;
            }

            DB::table('tipos_metodo_pago')->insert([
                ...$tipo,
                'campos' => $campos,
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('tipos_metodo_pago')->where('codigo', 'paypal')->delete();

        Schema::table('metodos_pago', function (Blueprint $table) {
            $table->dropColumn('tipo_cuenta');
        });

        Schema::table('tipos_metodo_pago', function (Blueprint $table) {
            $table->dropColumn('campos');
        });
    }
};
