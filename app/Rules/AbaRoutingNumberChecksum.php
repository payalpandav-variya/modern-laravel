<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * ABA Routing Number Checksum Validation Rule
 *
 * Validates U.S. ABA routing numbers using the standard checksum algorithm.
 * The ABA routing number is a 9-digit code used to identify financial institutions
 * for electronic funds transfers in the United States.
 */
class AbaRoutingNumberChecksum implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * Implements the ValidationRule interface required by Laravel 11+.
     * This method is called automatically by Laravel's validator.
     *
     * @param  string  $attribute  The name of the attribute being validated
     * @param  mixed  $value  The value of the attribute
     * @param  Closure  $fail  The callback to invoke with validation error messages
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->passes($attribute, $value)) {
            $fail('The :attribute failed checksum validation.');
        }
    }

    /**
     * Determine if the validation passes.
     *
     * Validates the routing number using the ABA checksum formula:
     *
     *   3 × (d1 + d4 + d7)
     * + 7 × (d2 + d5 + d8)
     * + 1 × (d3 + d6 + d9)
     *
     * The result must be divisible by 10 (sum % 10 === 0) for the routing number to be valid.
     *
     * @param  string  $attribute  The name of the attribute being validated
     * @param  mixed  $value  The value of the attribute
     * @return bool True if the routing number passes validation; false otherwise
     */
    public function passes(string $attribute, mixed $value): bool
    {
        // First, validate the format: must be exactly 9 digits
        if (! preg_match('/^\d{9}$/', $value)) {
            return false;
        }

        $digits = str_split($value);

        // Apply the ABA checksum formula:
        // 3×(d1+d4+d7) + 7×(d2+d5+d8) + 1×(d3+d6+d9)
        $sum = 3 * ($digits[0] + $digits[3] + $digits[6])
            + 7 * ($digits[1] + $digits[4] + $digits[7])
            + 1 * ($digits[2] + $digits[5] + $digits[8]);

        return $sum % 10 === 0;
    }
}
