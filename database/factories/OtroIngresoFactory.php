<?php

namespace Database\Factories;

use App\Models\OtroIngreso;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OtroIngreso>
 */
class OtroIngresoFactory extends Factory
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
            ? fake()->randomFloat(2, 100, 5000)
            : fake()->randomFloat(2, 10, 500);

        return [
            'fecha' => fake()->dateTimeBetween('-6 months', 'now')->format('Y-m-d'),
            'concepto' => fake()->sentence(3),
            'monto' => $monto,
            'moneda' => $moneda,
            'tasa' => $tasa,
            'monto_usd' => round($monto / $tasa, 2),
            'referencia' => fake()->optional()->bothify('OTR-####'),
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
}
