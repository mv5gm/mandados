<?php

namespace Database\Factories;

use App\Models\Conductor;
use App\Models\MetodoPagoConductor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MetodoPagoConductor>
 */
class MetodoPagoConductorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conductor_id' => Conductor::factory(),
            'tipo' => MetodoPagoConductor::TIPO_PAGO_MOVIL,
            'banco' => fake()->randomElement(['Banesco', 'BFC', 'Banco de Venezuela', 'BOD']),
            'titular' => fake()->name(),
            'cedula' => fake()->unique()->cedula(),
            'telefono' => fake()->phoneNumber(),
            'email' => fake()->safeEmail(),
            'id_billetera' => fake()->uuid(),
            'predeterminado' => true,
        ];
    }
}
