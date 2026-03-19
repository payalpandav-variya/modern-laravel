<?php

namespace Database\Factories;

use App\Enums\GatewayPaymentType;
use App\Enums\GatewayStatus;
use App\Models\Gateway;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;

/**
 * @extends Factory<Gateway>
 */
class GatewayFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * This returns the bare minimum for a gateway with ACH payment type.
     * The status defaults to inactive to prevent validation conflicts when
     * creating multiple gateways for the same merchant and payment type.
     *
     * To create more rich random data, use the provided states and methods.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_type' => GatewayPaymentType::ACH->value,
            'gateway_adapter' => 'payliance',
            'credentials' => [
                'api_key' => fake()->uuid(),
            ],
            'status' => GatewayStatus::Inactive->value,
        ];
    }

    /**
     * Set the gateway to active status.
     * - `status` is set to 'Active'.
     *
     * Note: Only one active or sandbox gateway per payment type is allowed per merchant.
     *
     * @return static The factory instance with active status set.
     */
    public function active(): static
    {
        return $this->state(function (array $attributes) {
            return array_merge($attributes, [
                'status' => GatewayStatus::Active->value,
            ]);
        });
    }

    /**
     * Set the gateway to inactive status.
     * - `status` is set to 'Inactive'.
     *
     * @return static The factory instance with inactive status set.
     */
    public function inactive(): static
    {
        return $this->state(function (array $attributes) {
            return array_merge($attributes, [
                'status' => GatewayStatus::Inactive->value,
            ]);
        });
    }

    /**
     * Set the gateway to sandbox status.
     * - `status` is set to 'Sandbox'.
     *
     * Note: Only one active or sandbox gateway per payment type is allowed per merchant.
     *
     * @return static The factory instance with sandbox status set.
     */
    public function sandbox(): static
    {
        return $this->state(function (array $attributes) {
            return array_merge($attributes, [
                'status' => GatewayStatus::Sandbox->value,
            ]);
        });
    }

    /**
     * Set specific credentials for the gateway.
     * - `credentials` is encrypted and set to the provided credentials array.
     *
     * @param  array  $credentials  Associative array with credential fields:
     *                              - `api_key` (string): API key for the gateway.
     *                              - `secret_key` (string): Secret key for the gateway.
     *                              - Additional gateway-specific credentials as needed.
     * @return static The factory instance with the specified credentials set.
     */
    public function withCredentials(array $credentials): static
    {
        return $this->state(function (array $attributes) use ($credentials) {
            return array_merge($attributes, [
                'credentials' => Crypt::encrypt($credentials),
            ]);
        });
    }

    /**
     * Set a specific gateway adapter.
     * - `gateway_adapter` is set to the provided adapter class name.
     *
     * @param  string  $adapter  The fully qualified adapter class name to assign to the gateway.
     * @return static The factory instance with the specified adapter set.
     */
    public function withAdapter(string $adapter): static
    {
        return $this->state(function (array $attributes) use ($adapter) {
            return array_merge($attributes, [
                'gateway_adapter' => $adapter,
            ]);
        });
    }

    /**
     * Configure the factory's behavior after making a Gateway instance.
     *
     * This method is called automatically when the factory is used to
     * create or make a Gateway model. Here, we customize visibility:
     *
     * - `makeVisible(['credentials'])` ensures that
     *   these sensitive attributes are accessible when using `make()` or `create()`.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (Gateway $gateway) {
            $gateway->makeVisible(['credentials']);
        });
    }
}
