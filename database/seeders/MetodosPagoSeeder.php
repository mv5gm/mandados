<?php

namespace Database\Seeders;

use App\Models\MetodoPago;
use App\Models\TipoMetodoPago;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class MetodosPagoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (config('pagos_empresa.metodos', []) as $tipo => $detalles) {
            /** @var Collection<string, string> $datos */
            $datos = collect($detalles['datos'] ?? [])
                ->mapWithKeys(fn (array $dato): array => [
                    $dato['label'] => $dato['value'],
                ]);

            $configuracionTipo = TipoMetodoPago::query()
                ->where('codigo', $tipo)
                ->first();

            MetodoPago::query()->firstOrCreate(
                [
                    'tipo' => $tipo,
                    'es_empresa' => true,
                ],
                [
                    'nombre' => $detalles['label'],
                    'moneda' => $configuracionTipo?->moneda ?? $detalles['moneda'],
                    'conductor_id' => null,
                    'referencia_requerida' => $configuracionTipo?->referencia_requerida
                        ?? $detalles['referencia_requerida'],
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
                ],
            );
        }
    }
}
