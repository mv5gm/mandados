<?php

namespace Database\Factories;

use App\Models\Viaje;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Viaje>
 */
class ViajeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'VJE-'.strtoupper(fake()->lexify('????????')),
            'conductor_id' => null,
            'tipo_servicio' => 'estándar',
            'estado' => Viaje::ESTADO_ABIERTO,
            'fecha_agendada' => today(),
            'hora_corte' => now()->addHour(),
            'asignado_el' => null,
            'completado_el' => null,
        ];
    }

    public function asignado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Viaje::ESTADO_ASIGNADO,
            'asignado_el' => now(),
        ]);
    }

    public function completado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Viaje::ESTADO_COMPLETADO,
            'asignado_el' => now()->subDay(),
            'completado_el' => now(),
        ]);
    }
}
