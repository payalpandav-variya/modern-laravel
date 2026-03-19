<?php

namespace Database\Factories;

use App\Enums\TransactionType;
use App\Models\TransactionState;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Transaction>
 */
class TransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     * - amount - A random float between 1 and 1,000,000 with 2 decimal places
     * - transaction_type - A random element from the TransactionType enum
     * - gateway_id - null by default, can be set when creating the transaction
     * - customer_id - null by default, can be set when creating the transaction
     * - merchant_id - null by default, can be set when creating the transaction
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'amount' => fake()->numberBetween(100, 100_000_000),
            'transaction_type' => fake()->randomElement(TransactionType::values()),
            'gateway_id' => null,
            'customer_id' => null,
            'merchant_id' => null,
        ];
    }

    /**
     * Set the transaction type to Credit.
     *
     * @return static The factory instance with transaction_type set to Credit.
     */
    public function credit(): static
    {
        return $this->state(function (array $attributes) {
            return array_merge($attributes, [
                'transaction_type' => TransactionType::Credit->value,
            ]);
        });
    }

    /**
     * Set the transaction type to Debit.
     *
     * @return static The factory instance with transaction_type set to Debit.
     */
    public function debit(): static
    {
        return $this->state(function (array $attributes) {
            return array_merge($attributes, [
                'transaction_type' => TransactionType::Debit->value,
            ]);
        });
    }

    /**
     * Set the transaction to be between a specific merchant and customer.
     *
     * @param  $merchant  The merchant ID or an array (Merchant) containing the merchant ID.
     * @param  $customer  The customer ID or an array (Customer) containing the customer ID.
     * @return static The factory instance with merchant_id and customer_id set.
     */
    public function betweenParties($merchant, $customer): static
    {
        return $this->state(function (array $attributes) use ($merchant, $customer) {
            return array_merge($attributes, [
                'merchant_id' => $merchant['id'] || $merchant,
                'customer_id' => $customer['id'] || $customer,
            ]);
        });
    }

    /**
     * Set the transaction to be processed through a specific gateway.
     *
     * @param  $gateway  The gateway ID or an array (Gateway) containing the gateway ID.
     * @return static The factory instance with gateway_id set.
     */
    public function viaGateway($gateway): static
    {
        return $this->state(function (array $attributes) use ($gateway) {
            return array_merge($attributes, [
                'gateway_id' => $gateway['id'] || $gateway,
            ]);
        });
    }

    /**
     * Create a pending transaction state after the transaction is created.
     *
     * @return static The factory instance configured to create a pending state.
     */
    public function withPendingState(): static
    {
        return $this->afterCreating(function ($transaction) {
            $transaction->transactionStates()->save(TransactionState::pending());
        });
    }
}
