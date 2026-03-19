<?php

namespace App\Http\Requests;

use App\Enums\AccountType;
use App\Enums\GatewayPaymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Handles validation for creating or updating a Payment Method.
 */
class PaymentMethodRequest extends FormRequest
{
    /**
     * Define the validation rules for the Payment Method request.
     *
     * Each field is validated based on business and format constraints:
     * - `payment_type` must be a valid enum value of {@see GatewayPaymentType}.
     * - `account_type` must be a valid enum value of {@see AccountType}.
     * - `account_number` must contain only digits, with a length between 3 and 17.
     * - `routing_number` must be exactly 9 digits and pass the ABA checksum validation.
     *
     * @param  string|null  $prefix  An optional prefix to prepend to each field name in the rules.
     *                               This is optional because a PaymentMethod might be nested in other requests such as transactions.
     * @return array<string, array<int, mixed>> An associative array of validation rules.
     */
    public function rules($prefix = null): array
    {
        return [
            $prefix ? $prefix.'payment_type' : 'payment_type' => ['required_without:'.($prefix ? $prefix.'id' : 'id'), Rule::in(GatewayPaymentType::values())],
            $prefix ? $prefix.'account_type' : 'account_type' => ['required_without:'.($prefix ? $prefix.'id' : 'id'), Rule::in(AccountType::values())],
            $prefix ? $prefix.'account_number' : 'account_number' => ['required_without:'.($prefix ? $prefix.'id' : 'id'), 'digits_between:6,17'],
            $prefix ? $prefix.'routing_number' : 'routing_number' => ['required_without:'.($prefix ? $prefix.'id' : 'id'), 'digits:9', 'aba_check:valid'],
            $prefix ? $prefix.'id' : 'id' => ['sometimes', 'prohibits:'.($prefix ? $prefix.'payment_type' : 'payment_type'), 'string'],
        ];
    }

    /**
     * Define custom error messages for specific validation failures.
     *
     * This helps return user-friendly error messages instead of
     * generic ones when validation fails for specific rules.
     *
     * @return array<string, string> An associative array mapping rule keys to custom messages.
     */
    public function messages(): array
    {
        return [
            'payment_type.in' => "The selected payment type is invalid. Only 'ACH' is supported.",
            'account_type.in' => "The selected account type is invalid. Only 'checking' or 'savings' are supported.",

            'payment_type.required_without' => 'The payment type field is required.',
            'account_type.required_without' => 'The account type field is required.',
            'account_number.required_without' => 'The account number field is required.',
            'routing_number.required_without' => 'The routing number field is required.',
        ];
    }
}
