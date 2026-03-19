<?php

namespace Database\Factories;

use App\Enums\MerchantStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Merchant>
 */
class MerchantFactory extends Factory
{
    /**
     * Define the model's default state.
     * - client_id - A unique, human-readable client ID in the format "APG-XXXXX".
     * - name - The merchant's company name
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
            'name' => generateValidText(),
            'state' => fake()->randomElement(MerchantStatus::cases()),
        ];
    }
}
