<?php

namespace Database\Factories;

use App\Models\HistorialEstadoPedido;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HistorialEstadoPedido>
 */
class HistorialEstadoPedidoFactory extends Factory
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
            'estado' => Pedido::STATUS_RECEIVED,
            'notas' => fake()->optional()->text(),
            'cambiado_por' => User::factory(),
        ];
    }
}
