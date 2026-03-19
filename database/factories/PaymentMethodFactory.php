<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Enums\GatewayPaymentType;
use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentMethod>
 */
class PaymentMethodFactory extends Factory
{
    /**
     * Define the default state of a PaymentMethod.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $acc_no = fake()->numerify('#########');
        $last4 = substr($acc_no, -4);

        return [
            'payment_type' => GatewayPaymentType::ACH->value,
            'account_type' => fake()->randomElement(AccountType::cases()),
            'account_number' => $acc_no,
            'account_last4' => $last4,
            'routing_number' => $this->generateValidRoutingNumber(),
        ];
    }

    /**
     * Set the account type to checking.
     */
    public function checking(): static
    {
        return $this->state(fn (array $attributes) => [
            'account_type' => AccountType::Checking->value,
        ]);
    }

    /**
     * Set the account type to checking.
     */
    public function savings(): static
    {
        return $this->state(fn (array $attributes) => [
            'account_type' => AccountType::Savings->value,
        ]);
    }

    /**
     * Generate a PaymentMethod with a valid routing number.
     */
    public function withValidRouting(): static
    {
        return $this->state(fn (array $attributes) => [
            'routing_number' => $this->generateValidRoutingNumber(), // Uses your checksum generator
        ]);
    }

    /**
     * Generate a PaymentMethod with an invalid routing number.
     */
    public function withInvalidRouting(): static
    {
        return $this->state(fn (array $attributes) => [
            'routing_number' => $this->generateInvalidRoutingNumber(),
        ]);
    }

    /**
     * Generate a random valid 9-digit ACH routing number.
     *
     * ACH routing numbers use a checksum formula to ensure validity:
     * 3*(d1 + d4 + d7) + 7*(d2 + d5 + d8) + 1*(d3 + d6 + d9) ≡ 0 (mod 10)
     *
     * Steps:
     * 1. Generate the first 8 digits randomly.
     * 2. Compute the 9th digit (checksum) so that the total satisfies the formula.
     *
     * @return string A valid 9-digit ACH routing number.
     */
    private function generateValidRoutingNumber(): string
    {
        // Generate first 8 digits randomly
        $digits = array_map(fn () => fake()->numberBetween(0, 9), range(1, 8));

        // Calculate checksum for 9th digit
        $sum = 3 * ($digits[0] + $digits[3] + $digits[6])
            + 7 * ($digits[1] + $digits[4] + $digits[7])
            + 1 * ($digits[2] + $digits[5]);

        $digits[8] = (10 - ($sum % 10)) % 10;

        return implode('', $digits);
    }

    /**
     * Generate a random invalid 9-digit ACH routing number.
     *
     * This method intentionally breaks the checksum:
     * 1. First, generate a valid routing number using generateRoutingNumber().
     * 2. Alter the last digit so the checksum validation fails.
     *
     * This ensures the number is always invalid.
     *
     * @return string An invalid 9-digit ACH routing number.
     */
    private function generateInvalidRoutingNumber(): string
    {
        $validRoutingNumber = $this->generateValidRoutingNumber();

        // Flip the last digit so checksum is definitely wrong
        $digits = str_split($validRoutingNumber);
        $digits[8] = ($digits[8] + 1) % 10;

        return implode('', $digits);
    }

    /**
     * Configure the factory's behavior after making a PaymentMethod instance.
     *
     * This method is called automatically when the factory is used to
     * create or make a PaymentMethod model. Here, we customize visibility:
     *
     * - `makeVisible(['account_number', 'routing_number'])` ensures that
     *   these sensitive attributes are accessible when using `make()` or `create()`.
     * - `makeHidden('account_last4')` hides the derived last-4-digits field
     *   from default serialization, so it won't appear in arrays or JSON unless explicitly requested.
     *
     * This is useful for testing or seeding scenarios where we want to
     * inspect full bank account details without exposing `account_last4` by default.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (PaymentMethod $paymentMethod) {
            $paymentMethod->makeVisible(['account_number', 'routing_number'])
                ->makeHidden('account_last4');
        });
    }
}
