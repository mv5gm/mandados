<?php

namespace Database\Factories;

use App\Models\Gasto;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Gasto>
 */
class GastoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $moneda = fake()->randomElement(['USD', 'VES']);
        $tasa = $moneda === 'VES' ? fake()->randomFloat(4, 30, 60) : 1;
        $monto = $moneda === 'VES'
            ? fake()->randomFloat(2, 100, 3000)
            : fake()->randomFloat(2, 5, 120);

        return [
            'fecha' => fake()->dateTimeBetween('-6 months', 'now')->format('Y-m-d'),
            'categoria' => fake()->randomElement(array_keys(Gasto::CATEGORIAS)),
            'concepto' => fake()->sentence(3),
            'monto' => $monto,
            'moneda' => $moneda,
            'tasa' => $tasa,
            'monto_usd' => round($monto / $tasa, 2),
            'referencia' => fake()->optional()->bothify('GST-####'),
            'notas' => fake()->optional()->sentence(),
            'creado_por' => User::factory(),
        ];
    }

    public function dolares(): static
    {
        return $this->state(fn (array $attributes) => [
            'moneda' => 'USD',
            'tasa' => 1,
            'monto_usd' => $attributes['monto'],
        ]);
    }

    public function bolivares(): static
    {
        return $this->state(fn (array $attributes) => [
            'moneda' => 'VES',
        ]);
    }
}
