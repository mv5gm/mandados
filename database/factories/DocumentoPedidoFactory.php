<?php

namespace Database\Factories;

use App\Models\DocumentoPedido;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentoPedido>
 */
class DocumentoPedidoFactory extends Factory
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
            'tipo' => DocumentoPedido::TIPO_CEDULA_CLIENTE,
            'ruta' => 'documentos/'.fake()->uuid().'.jpg',
            'estado' => DocumentoPedido::ESTADO_APROBADO,
            'subido_por' => User::factory(),
        ];
    }
}
