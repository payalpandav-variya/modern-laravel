<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * Define a User's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role' => fake()->randomElement(UserRole::cases()),
        ];
    }

    /**
     * Create a user that has the role MerchantAdmin.
     */
    public function merchantAdmin(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::MerchantAdmin,
        ]);
    }

    /**
     * Create a user that has the role GlobalSuperAdmin.
     */
    public function globalSuperAdmin(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::GlobalSuperAdmin,
        ]);
    }

    /**
     * Create a Sanctum personal access token after the user is persisted.
     *
     * If the role is GlobalSuperAdmin, the token will have all abilities
     * otherwise it will have no abilities.
     */
    public function withApiKey(): static
    {
        return $this->afterCreating(function (User $user) {
            $abilities = User::PERMISSION_MERCHANT_ADMIN;

            if ($user->role == UserRole::GlobalSuperAdmin) {
                $abilities = User::PERMISSION_GLOBAL_SUPER_ADMIN;
            }

            $new = $user->createToken('default', $abilities);
            $user->api_key = $new->plainTextToken;
            $user->withAccessToken($new->accessToken);
        });
    }
}
