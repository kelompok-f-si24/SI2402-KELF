<?php

namespace Database\Factories;

use App\Models\Cv;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cv>
 */
class CvFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->jobSeeker(),
            'file_path' => 'cvs/'.fake()->uuid().'.pdf',
            'original_name' => 'CV.pdf',
            'size' => fake()->numberBetween(100_000, 1_500_000),
        ];
    }
}
