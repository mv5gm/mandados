<?php

namespace Database\Factories;

use App\Models\TipoMetodoPago;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TipoMetodoPago>
 */
class TipoMetodoPagoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $codigo = fake()->unique()->slug(2);

        return [
            'codigo' => $codigo,
            'nombre' => ucfirst(str_replace('-', ' ', $codigo)),
            'moneda' => fake()->randomElement(['USD', 'VES']),
            'referencia_requerida' => true,
            'activo' => true,
            'orden' => 0,
        ];
    }
}
