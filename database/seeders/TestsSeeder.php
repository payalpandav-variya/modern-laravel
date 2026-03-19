<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Gateway;
use App\Models\Merchant;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TestsSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * In the test scenario this data is not explicitly used, but it is
     * helpful to have a realistic dataset in place when running tests so
     * that our tests don't inadvertently pass based on an empty database state.
     */
    public function run(): void
    {
        $superGlobalAdmin = User::factory()
            ->globalSuperAdmin()
            ->withApiKey()
            ->create();

        dump('*** LOCAL DEV SUPER GLOBAL ADMIN API KEY *** '.$superGlobalAdmin->api_key);

        $merchantAdmin = User::factory()
            ->merchantAdmin()
            ->withApiKey()
            ->create();

        $merchants = Merchant::factory()->count(2)->create();

        foreach ($merchants as $merchant) {
            $merchant->users()->attach($merchantAdmin->id, [
                'id' => (string) Str::ulid(),
            ]);

            $businessCustomers = Customer::factory()
                ->business()
                ->count(1)
                ->for($merchant)
                ->create();

            $individualCustomers = Customer::factory()
                ->individual()
                ->count(1)
                ->for($merchant)
                ->create();

            $merchant->gateways()->save(Gateway::factory()->active()->make());

            $merchant->gateways()->save(Gateway::factory()->inactive()->make());

            foreach ($businessCustomers->concat($individualCustomers) as $customer) {
                PaymentMethod::factory()->create([
                    'customer_id' => $customer->id,
                    'merchant_id' => $merchant->id,
                ]);
            }
        }
    }
}
