<?php

namespace Database\Factories;

use App\Models\Conductor;
use App\Models\Pedido;
use App\Models\TransaccionBilletera;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransaccionBilletera>
 */
class TransaccionBilleteraFactory extends Factory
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
            'pedido_id' => Pedido::factory(),
            'tipo' => TransaccionBilletera::TIPO_INGRESO,
            'monto' => fake()->randomFloat(2, 50, 500),
            'saldo_final' => fake()->randomFloat(2, 0, 500),
            'descripcion' => fake()->sentence(),
            'creado_por' => User::factory(),
        ];
    }
}
