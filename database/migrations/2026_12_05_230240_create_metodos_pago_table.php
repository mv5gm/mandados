<?php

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
        Schema::create('metodos_pago', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('tipo', 30)->index();
            $table->string('moneda', 3)->default('USD');
            $table->boolean('es_empresa')->default(false)->index();
            $table->foreignId('conductor_id')->nullable()->constrained('conductores')->cascadeOnDelete();
            $table->boolean('referencia_requerida')->default(false);
            $table->string('banco', 60)->nullable();
            $table->string('titular', 120)->nullable();
            $table->string('cedula', 20)->nullable();
            $table->string('cuenta', 60)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('id_billetera', 120)->nullable();
            $table->boolean('predeterminado')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index(['es_empresa', 'activo']);
            $table->index(['conductor_id', 'predeterminado']);
        });

        self::sembrarEmpresa();

        if (Schema::hasTable('conductores_metodos_pago')) {
            DB::table('conductores_metodos_pago')
                ->orderBy('id')
                ->get()
                ->each(function (object $metodo): void {
                    DB::table('metodos_pago')->insert([
                        'id' => $metodo->id,
                        'nombre' => self::nombrePorTipo($metodo->tipo),
                        'tipo' => $metodo->tipo,
                        'moneda' => $metodo->tipo === 'pago_movil' ? 'VES' : 'USD',
                        'es_empresa' => false,
                        'conductor_id' => $metodo->conductor_id,
                        'referencia_requerida' => false,
                        'banco' => $metodo->banco,
                        'titular' => $metodo->titular,
                        'cedula' => $metodo->cedula,
                        'cuenta' => null,
                        'telefono' => $metodo->phone,
                        'email' => $metodo->email,
                        'id_billetera' => $metodo->id_billetera,
                        'predeterminado' => $metodo->predeterminado,
                        'activo' => true,
                        'created_at' => $metodo->created_at,
                        'updated_at' => $metodo->updated_at,
                    ]);
                });

            Schema::drop('conductores_metodos_pago');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('conductores_metodos_pago')) {
            Schema::drop('conductores_metodos_pago');
        }

        Schema::create('conductores_metodos_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conductor_id')->constrained('conductores')->cascadeOnDelete();
            $table->string('tipo', 20)->index();
            $table->string('banco', 60)->nullable();
            $table->string('titular', 120)->nullable();
            $table->string('cedula', 20)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('id_billetera', 120)->nullable();
            $table->boolean('predeterminado')->default(false);
            $table->timestamps();

            $table->index(['conductor_id', 'predeterminado']);
        });

        if (Schema::hasTable('metodos_pago')) {
            DB::table('metodos_pago')
                ->where('es_empresa', false)
                ->whereNotNull('conductor_id')
                ->orderBy('id')
                ->get()
                ->each(function (object $metodo): void {
                    DB::table('conductores_metodos_pago')->insert([
                        'id' => $metodo->id,
                        'conductor_id' => $metodo->conductor_id,
                        'tipo' => $metodo->tipo,
                        'banco' => $metodo->banco,
                        'titular' => $metodo->titular,
                        'cedula' => $metodo->cedula,
                        'phone' => $metodo->telefono,
                        'email' => $metodo->email,
                        'id_billetera' => $metodo->id_billetera,
                        'predeterminado' => $metodo->predeterminado,
                        'created_at' => $metodo->created_at,
                        'updated_at' => $metodo->updated_at,
                    ]);
                });

            Schema::drop('metodos_pago');
        }
    }

    /**
     * Carga las cuentas de cobro de la empresa que antes vivían en config.
     */
    private static function sembrarEmpresa(): void
    {
        foreach (config('pagos_empresa.metodos', []) as $tipo => $detalles) {
            $existe = DB::table('metodos_pago')
                ->where('es_empresa', true)
                ->where('tipo', $tipo)
                ->exists();

            if ($existe) {
                continue;
            }

            $datos = collect($detalles['datos'] ?? [])
                ->mapWithKeys(fn (array $dato): array => [
                    $dato['label'] => $dato['value'],
                ]);

            DB::table('metodos_pago')->insert([
                'nombre' => $detalles['label'],
                'tipo' => $tipo,
                'moneda' => $detalles['moneda'],
                'es_empresa' => true,
                'conductor_id' => null,
                'referencia_requerida' => $detalles['referencia_requerida'],
                'banco' => $datos->get('Banco'),
                'titular' => $datos->get('Titular'),
                'cedula' => $datos->get('RIF') ?? $datos->get('Cédula'),
                'cuenta' => $datos->get('Cuenta'),
                'telefono' => $datos->get('Teléfono'),
                'email' => $datos->first(
                    fn (string $value, string $label): bool => str_starts_with($label, 'Correo'),
                ),
                'id_billetera' => $datos->first(
                    fn (string $value, string $label): bool => str_starts_with($label, 'ID de billetera')
                        || str_starts_with($label, 'Usuario'),
                ),
                'predeterminado' => false,
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private static function nombrePorTipo(string $tipo): string
    {
        return match ($tipo) {
            'pago_movil' => 'Pago móvil',
            'binance' => 'Binance',
            'bybit' => 'Bybit',
            'airtm' => 'Airtm',
            'zinli' => 'Zinli',
            'wally' => 'Wally',
            default => ucfirst(str_replace('_', ' ', $tipo)),
        };
    }
};
