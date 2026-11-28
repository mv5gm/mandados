<?php

namespace Database\Factories;

use App\Models\CalificacionPedido;
use App\Models\Conductor;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CalificacionPedido>
 */
class CalificacionPedidoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pedido_id' => Pedido::factory(),
            'cliente_id' => User::factory(),
            'conductor_id' => Conductor::factory(),
            'puntuacion' => fake()->numberBetween(1, 5),
            'comentario' => fake()->optional()->sentence(),
        ];
    }
}
