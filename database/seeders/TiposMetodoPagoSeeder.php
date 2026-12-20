<?php

namespace Database\Seeders;

use App\Models\TipoMetodoPago;
use Illuminate\Database\Seeder;

class TiposMetodoPagoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $camposPorTipo = TipoMetodoPago::camposPorTipo();

        foreach (TipoMetodoPago::predeterminados() as $tipo) {
            TipoMetodoPago::query()->updateOrCreate(
                ['codigo' => $tipo['codigo']],
                [
                    'nombre' => $tipo['nombre'],
                    'moneda' => $tipo['moneda'],
                    'referencia_requerida' => $tipo['referencia_requerida'],
                    'campos' => $camposPorTipo[$tipo['codigo']] ?? [],
                    'activo' => true,
                    'orden' => $tipo['orden'],
                ],
            );
        }
    }
}
