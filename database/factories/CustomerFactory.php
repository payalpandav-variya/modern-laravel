<?php

namespace Database\Factories;

use App\Enums\CustomerType;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * As there are two types of Customers (business and individual), this merely
     * returns an the bare minimum for a random type.
     *
     * Individual customers will have a `last_name` field, while business customers
     * will have a `business_name` field.
     *
     * To create more rich random data, use the provided states and methods.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $customer = [
            'type' => null,
            'business_name' => null,
            'street_1' => null,
            'street_2' => null,
            'city' => null,
            'state_province' => null,
            'country' => null,
            'postal_code' => null,
            'phone' => null,
            'email' => null,
            'first_name' => null,
            'last_name' => null,
        ];

        $type = $this->faker->randomElement(CustomerType::cases());
        if ($type === CustomerType::Individual) {
            return array_merge($customer, [
                'type' => CustomerType::Individual->value,
                'first_name' => generateValidText(),
                'last_name' => generateValidText(),
            ]);
        } else {
            return array_merge($customer, [
                'type' => CustomerType::Business->value,
                'business_name' => generateValidText(),
                'last_name' => generateValidText(),
            ]);
        }
    }

    /**
     * Set the customer type to individual alongside relevant fields.
     * - `type` is set to 'individual'.
     * - `last_name` is populated with a fake last name.
     *
     * @return static The factory instance with the individual customer type set.
     */
    public function individual(): static
    {
        return $this->state(function (array $attributes) {
            return array_merge($attributes, [
                'type' => 'individual',
                'last_name' => generateValidText(),
            ]);
        });
    }

    /**
     * Set the customer type to business alongside relevant fields.
     * - `type` is set to 'business'.
     * - `business_name` is populated with a fake company name.
     *
     * @return static The factory instance with the business customer type set.
     */
    public function business(): static
    {
        return $this->state(function (array $attributes) {
            return array_merge($attributes, [
                'type' => 'business',
                'business_name' => generateValidText(),
            ]);
        });
    }

    /**
     * Add address fields to the customer.
     *
     * @param  array  $address  Associative array with address fields:
     *                          - `street_1` (string): Street address line 1.
     *                          - `street_2` (string|null): Street address line 2.
     *                          - `city` (string): City.
     *                          - `state_province` (string): State or province.
     *                          - `country` (string): Country.
     *                          - `postal_code` (string): Postal or ZIP code.
     * @return static The factory instance with the address fields set.
     */
    public function withAddress(array $address = []): static
    {
        if (count($address) == 0) {
            $address = [
                'street_1' => fake()->streetAddress(),
                'street_2' => fake()->secondaryAddress(),
                'city' => fake()->city(),
                'state_province' => fake()->state(),
                'country' => fake()->country(),
                'postal_code' => fake()->postcode(),
            ];
        }

        return $this->state(function (array $attributes) use ($address) {
            return array_merge($attributes, $address);
        });
    }

    /**
     * Set a specific phone number for the customer.
     *
     * - `phone` is set to the provided phone number.
     *
     * @param  string  $phone  The optional phone number to assign to the customer.
     * @return static The factory instance with the specified phone number set.
     */
    public function withPhoneNumber(string $phone = ''): static
    {
        if (empty($phone)) {
            $phone = $this->generateValidPhoneNumber();
        }

        return $this->state(function (array $attributes) use ($phone) {
            return array_merge($attributes, ['phone' => $phone]);
        });
    }

    /**
     * Set a specific email address for the customer.
     * - `email` is set to the provided email address.
     *
     * @param  string  $email  The optional email address to assign to the customer.
     * @return static The factory instance with the specified email address set.
     */
    public function withEmail(string $email = ''): static
    {
        if (empty($email)) {
            $email = fake()->unique()->safeEmail();
        }

        return $this->state(function (array $attributes) use ($email) {
            return array_merge($attributes, ['email' => $email]);
        });
    }

    /**
     * Set a specific first name for the customer.
     * - `first_name` is set to the provided first name.
     *
     * @param  string  $firstName  The optional first name to assign to the customer.
     * @return static The factory instance with the specified first name set.
     */
    public function withFirstName(string $firstName): static
    {
        if (empty($firstName)) {
            $firstName = generateValidText();
        }

        return $this->state(function (array $attributes) use ($firstName) {
            return array_merge($attributes, ['first_name' => $firstName]);
        });
    }

    /**
     * Set a specific last name for the customer.
     * - `last_name` is set to the provided last name.
     *
     * @param  string  $lastName  The optional last name to assign to the customer.
     * @return static The factory instance with the specified last name set.
     */
    public function withLastName(string $lastName): static
    {
        if (empty($lastName)) {
            $lastName = generateValidText();
        }

        return $this->state(function (array $attributes) use ($lastName) {
            return array_merge($attributes, ['last_name' => $lastName]);
        });
    }

    /**
     * Set both first and last names for the customer.
     * - `first_name` is set to the provided first name.
     * - `last_name` is set to the provided last name.
     *
     * @param  string  $firstName  The first name to assign to the customer.
     * @param  string  $lastName  The last name to assign to the customer.
     * @return static The factory instance with both first and last names set.
     */
    public function withFullName(string $firstName, string $lastName): static
    {
        return $this->withFirstName($firstName)->withLastName($lastName);
    }

    /**
     * Generate a valid-looking international phone number.
     *
     * - Randomly selects a country calling code from a predefined list.
     * - Generates a 10-digit numeric phone number.
     * - Ensures the number does not start with 0.
     * - Returns the phone number in international format: `<country_code> <number>`.
     *
     * Note:
     * This method generates syntactically valid phone numbers only.
     * It does not guarantee that the number is assigned or reachable.
     *
     * @return string A randomly generated international phone number.
     */
    private function generateValidPhoneNumber(): string
    {
        $countryCodes = ['+1', '+44', '+91', '+61', '+49', '+33', '+55'];

        $code = $countryCodes[array_rand($countryCodes)];

        $number = rand(1, 9);
        for ($i = 0; $i < 9; $i++) {
            $number .= rand(0, 9);
        }

        return "{$code} {$number}";
    }
}
