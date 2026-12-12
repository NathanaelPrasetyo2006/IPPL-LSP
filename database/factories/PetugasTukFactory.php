<?php

namespace Database\Factories;

use App\Models\PetugasTuk;
use App\Models\Tuk;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PetugasTuk>
 */
class PetugasTukFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_user' => User::factory()->petugasTuk(),
            'id_tuk' => Tuk::factory(),
            'nama' => fake()->name(),
            'no_telp' => '08'.fake()->numerify('##########'),
        ];
    }
}
