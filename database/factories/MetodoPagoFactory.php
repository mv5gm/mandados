<?php

namespace Database\Factories;

use App\Models\Conductor;
use App\Models\MetodoPago;
use App\Models\Pedido;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MetodoPago>
 */
class MetodoPagoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Pago móvil',
            'tipo' => MetodoPago::TIPO_PAGO_MOVIL,
            'moneda' => 'VES',
            'es_empresa' => false,
            'conductor_id' => Conductor::factory(),
            'referencia_requerida' => false,
            'banco' => fake()->randomElement(['Banesco', 'BFC', 'Banco de Venezuela', 'BOD']),
            'titular' => fake()->name(),
            'cedula' => fake()->unique()->numerify('V-########'),
            'cuenta' => null,
            'telefono' => fake()->phoneNumber(),
            'email' => fake()->safeEmail(),
            'id_billetera' => fake()->uuid(),
            'predeterminado' => true,
            'activo' => true,
        ];
    }

    public function empresa(): static
    {
        return $this->state(fn (array $attributes): array => [
            'nombre' => 'Transferencia Bs',
            'tipo' => Pedido::PAYMENT_TRANSFER_VES,
            'moneda' => 'VES',
            'es_empresa' => true,
            'conductor_id' => null,
            'referencia_requerida' => true,
            'banco' => 'Banco de Venezuela',
            'titular' => 'Mandados Paria',
            'cedula' => 'J-000000000-0',
            'cuenta' => '0000 0000 0000 0000 0000',
            'telefono' => '0424-0000000',
            'email' => null,
            'id_billetera' => null,
            'predeterminado' => false,
        ]);
    }
}
