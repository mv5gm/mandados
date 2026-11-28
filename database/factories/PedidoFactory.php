<?php

namespace Database\Factories;

use App\Models\Pedido;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pedido>
 */
class PedidoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $tasa = fake()->randomFloat(4, 30, 60);

        return [
            'code' => 'MND-'.fake()->numberBetween(100000, 999999),
            'cliente_id' => User::factory(),
            'viaje_id' => null,
            'tipo_servicio' => Pedido::SERVICE_TYPE_STANDARD,
            'estado' => Pedido::STATUS_RECEIVED,
            'client_uuid' => fake()->uuid(),
            'tracking_mrw' => fake()->bothify('MRW########'),
            'remitente' => fake()->name(),
            'rango_peso' => Pedido::WEIGHT_UNDER_2,
            'tipo_paquete' => Pedido::PACKAGE_ENVELOPE,
            'tipo_seguro' => Pedido::INSURANCE_BASIC,
            'valor_declarado_usd' => null,
            'tarifa_seguro_usd' => 0,
            'aceptacion_terminos_el' => now(),
            'sector_entrega' => fake()->randomElement(['Sector 1, Carúpano', 'Sector 4, Yaguaraparo', 'Sector 7, Yaguaraparo']),
            'calle_entrega' => fake()->streetName(),
            'referencia_entrega' => fake()->optional()->text(),
            'lat_entrega' => fake()->latitude(),
            'lon_entrega' => fake()->longitude(),
            'fecha_recogida_agendada' => today(),
            'pin_entrega' => fake()->numerify('####'),
            'foto_recogida' => null,
            'foto_entrega' => null,
            'firma_entrega' => null,
            'tarifa_base_usd' => 3.5,
            'total_usd' => 3.5,
            'tasa_cambio' => $tasa,
            'total_ves' => 5 * $tasa,
            'metodo_pago' => Pedido::PAYMENT_CASH_USD,
            'estado_pago' => Pedido::PAYMENT_PENDING,
            'comision_plataforma_porc' => 25,
            'comision_conductor_porc' => 75,
            'ganancia_conductor_usd' => 2.63,
            'ganancia_plataforma_usd' => 0.87,
            'aprobado_el' => null,
            'asignado_el' => null,
            'recogido_el' => null,
            'en_trayecto_el' => null,
            'entregado_el' => null,
            'cancelado_el' => null,
            'motivo_cancelacion' => null,
            'notas' => null,
        ];
    }

    public function estandar(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_servicio' => Pedido::SERVICE_TYPE_STANDARD,
        ]);
    }

    public function express(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_servicio' => Pedido::SERVICE_TYPE_EXPRESS,
            'tarifa_base_usd' => 10,
            'total_usd' => 10,
        ]);
    }

    public function recibido(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Pedido::STATUS_RECEIVED,
        ]);
    }

    public function aprobado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Pedido::STATUS_APPROVED,
            'aprobado_el' => now(),
        ]);
    }

    public function asignado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Pedido::STATUS_ASSIGNED,
            'asignado_el' => now(),
        ]);
    }

    public function entregado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Pedido::STATUS_DELIVERED,
            'entregado_el' => now(),
        ]);
    }
}
