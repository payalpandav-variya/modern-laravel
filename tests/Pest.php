<?php

use App\Enums\ApiRoutes;
use App\Enums\UserRole;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()
    ->extend(Tests\TestCase::class)
    ->beforeEach(function () {
        $this->seed(Database\Seeders\TestsSeeder::class);
    })
    ->in('Feature');

pest()
    ->extend(Tests\TestCase::class)
    ->afterEach(function () {
        \Illuminate\Support\Facades\Queue::clearResolvedInstances();
        \Illuminate\Support\Facades\Http::clearResolvedInstances();
        \Illuminate\Support\Facades\Bus::clearResolvedInstances();
    })
    ->in('Artisan', 'Integration');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeUlid', function () {
    return Str::isUlid($this->value);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Return a Faker-compatible pattern for human-readable text.
 */
function generateValidText(int $max = 50): string
{
    return substr(fake()->regexify('[A-Za-z0-9]+[ _\-#]?[A-Za-z0-9]+'), 0, $max);
}

/**
 * Create a global super admin user and store it on the test instance.
 */
function setupGlobalSuperAdmin(): void
{
    test()->globalSuperAdmin = User::factory()
        ->globalSuperAdmin()
        ->withApiKey()
        ->create();
}

/**
 * Create a merchant admin user and attach it to the global super admin.
 * Ensures that a global super admin exists before creating the merchant admin.
 */
function setupMerchantAdmin(): void
{
    test()->globalSuperAdmin ?? setupGlobalSuperAdmin();

    test()->merchantAdmin = test()
        ->withHeader('Authorization', 'Bearer '.test()->globalSuperAdmin->api_key)
        ->postJson(route(ApiRoutes::USERS), [
            'role' => UserRole::MerchantAdmin->value,
        ])
        ->assertOk()
        ->json('data');
}

/**
 * Create multiple merchants for the global super admin.
 * Stores the first two merchants as test()->merchant and test()->anotherMerchant.
 *
 * @param  int  $count  Number of merchants to create (default 3)
 */
function setupMerchantsForGlobalSuperAdmin(int $count = 3): void
{
    $merchants = array_map(
        fn () => test()
            ->withHeader('Authorization', 'Bearer '.test()->globalSuperAdmin->api_key)
            ->postJson(
                route(ApiRoutes::CREATE_MERCHANT),
                Merchant::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data'),
        range(1, $count)
    );

    test()->merchant = $merchants[0] ?? null;
    test()->anotherMerchant = $merchants[1] ?? null;
}

/**
 * Create multiple merchants and attach most of them to the merchant admin.
 * Stores the first two merchants as test()->merchant and test()->anotherMerchant,
 * and the last merchant as test()->unrelatedMerchant.
 *
 * @param  int  $count  Number of merchants to create (default 3)
 */
function setupMerchantsForMerchantAdmin(int $count = 3): void
{
    $merchants = collect(range(1, $count))->map(function ($i) use ($count) {
        $merchant = test()
            ->withHeader('Authorization', 'Bearer '.test()->globalSuperAdmin->api_key)
            ->postJson(route(ApiRoutes::CREATE_MERCHANT), Merchant::factory()->make()->toArray())
            ->assertCreated()
            ->json('data');

        // Attach all except the last one
        if ($i < $count) {
            test()
                ->withHeader('Authorization', 'Bearer '.test()->globalSuperAdmin->api_key)
                ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                    'user_id' => test()->merchantAdmin['id'],
                    'merchant_id' => $merchant['id'],
                ])
                ->assertOk();
        }

        return $merchant;
    })->values();

    test()->merchant = $merchants[0] ?? null;
    test()->anotherMerchant = $merchants[1] ?? null;
    test()->unrelatedMerchant = $merchants[$count - 1] ?? null;
}
