<?php

namespace Database\Factories;

use App\Models\NotaPredeterminada;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<NotaPredeterminada> */
class NotaPredeterminadaFactory extends Factory
{
    /** @return array{texto: string, activo: bool} */
    public function definition(): array
    {
        return ['texto' => fake()->unique()->sentence(3), 'activo' => true];
    }
}
