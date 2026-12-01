<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Patient>
 */
final class PatientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'email' => fake()->unique()->userName().'@gmail.com',
            'country_code' => '+598',
            'phone_number' => fake()->numerify('9########'),
            'document_photo_path' => 'patients/'.Str::uuid()->toString().'.jpg',
        ];
    }
}
