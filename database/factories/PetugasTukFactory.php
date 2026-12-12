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
            'nama' => fake()->name(),
            'no_telp' => '08'.fake()->numerify('##########'),
        ];
    }

    /**
     * Petugas yang memegang TUK tersebut; tanpa argumen, satu TUK baru dibuatkan.
     */
    public function diTuk(Tuk ...$tuk): static
    {
        return $this->afterCreating(function (PetugasTuk $petugas) use ($tuk) {
            $petugas->tuk()->sync(collect($tuk ?: [Tuk::factory()->create()])->pluck('id_tuk'));
        });
    }
}
