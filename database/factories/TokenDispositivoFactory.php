<?php

namespace Database\Factories;

use App\Models\TokenDispositivo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TokenDispositivo>
 */
class TokenDispositivoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'usuario_id' => User::factory(),
            'token' => fake()->unique()->bothify('dt-'.str_repeat('t', 32).'-####'),
            'plataforma' => TokenDispositivo::PLATFORM_ANDROID,
        ];
    }
}
