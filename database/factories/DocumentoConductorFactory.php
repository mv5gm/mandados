<?php

namespace Database\Factories;

use App\Models\Conductor;
use App\Models\DocumentoConductor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentoConductor>
 */
class DocumentoConductorFactory extends Factory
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
            'tipo' => DocumentoConductor::TIPO_CEDULA_FRENTE,
            'path' => 'documentos/'.fake()->uuid().'.jpg',
            'estado' => DocumentoConductor::ESTADO_APROBADO,
            'revision_el' => now(),
            'revision_por' => User::factory(),
            'notas' => fake()->optional()->text(),
        ];
    }

    public function pendiente(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => DocumentoConductor::ESTADO_PENDIENTE,
            'revision_el' => null,
            'revision_por' => null,
        ]);
    }
}
