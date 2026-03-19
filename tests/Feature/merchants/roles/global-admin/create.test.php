<?php

use App\Enums\ApiRoutes;
use App\Enums\MerchantStatus;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;

describe('POST /api/v1/merchants', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();

        // Clear the authentication guards to ensure each test is isolated
        // after making authenticated requests in setup.
        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to create a Merchant with a valid GlobalsuperAdmin API Token', function () {
        it('should respond with HTTP OK and the newly created Merchant', function () {
            $client_id = 'APG-'.fake()->unique()->numerify(str_repeat('#', 5));
            $name = generateValidText();
            $status = fake()->randomElement(MerchantStatus::cases());

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                    'client_id' => $client_id,
                    'name' => $name,
                    'state' => $status,
                ])
                ->assertCreated()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', fn ($id) => Str::isUlid($id))
                    ->where('client_id', $client_id)
                    ->where('name', $name)
                    ->where('state', $status->value)
                    ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                ));
        });

        describe('Without a client_id', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                        'name' => fake()->word(),
                        'state' => fake()->randomElement(MerchantStatus::cases()),
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The client id field is required.']);
            });
        });

        describe('With a client_id longer than 12 characters', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $client_id = 'APG-'.fake()->unique()->numerify(str_repeat('#', 15));

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                        'client_id' => $client_id,
                        'name' => fake()->word(),
                        'state' => fake()->randomElement(MerchantStatus::cases()),
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The client id field must not be greater than 12 characters. (and 1 more error)',
                    ]);
            });
        });

        describe('With a client_id not matching the APG-XXXXX format', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                collect([
                    'APG'.fake()->numerify(str_repeat('#', 5)), // missing dash
                    'APG-'.fake()->numerify(str_repeat('#', 4)), // only 4 digits
                    'apg-'.fake()->numerify(str_repeat('#', 5)), // lowercase
                    'APG-'.fake()->numerify(str_repeat('#', 6)), // 6 digits
                    'XYZ-'.fake()->numerify(str_repeat('#', 5)), // wrong prefix
                ])->each(function ($clientId) {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                            'client_id' => $clientId,
                            'name' => fake()->word(),
                            'state' => fake()->randomElement(MerchantStatus::cases()),
                        ])
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'Client ID must follow the format APG-XXXXX (5 digits).',
                        ]);
                });
            });
        });

        describe('With a duplicate client_id', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $client_id = 'APG-'.fake()->unique()->numerify(str_repeat('#', 5));

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                        'client_id' => $client_id,
                        'name' => fake()->word(),
                        'state' => fake()->randomElement(MerchantStatus::cases()),
                    ])
                    ->assertCreated();

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                        'client_id' => $client_id,
                        'name' => fake()->word(),
                        'state' => fake()->randomElement(MerchantStatus::cases()),
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The client id has already been taken.']);
            });
        });

        describe('Without a name', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                        'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
                        'state' => fake()->randomElement(MerchantStatus::cases()),
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The name field is required.']);
            });
        });

        describe('With a name longer than 250 characters', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $name = fake()->lexify(str_repeat('?', 251));

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                        'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
                        'name' => $name,
                        'state' => fake()->randomElement(MerchantStatus::cases()),
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The name field must not be greater than 250 characters.',
                    ]);
            });
        });

        describe('With a name containing invalid special characters', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $name = fake()->company().' @!$%^&*()';

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                        'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
                        'name' => $name,
                        'state' => fake()->randomElement(MerchantStatus::cases()),
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'Name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
                    ]);
            });
        });

        describe('Without a state', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                        'name' => fake()->word,
                        'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The state field is required.']);
            });
        });
    });

    describe('When a request is made to create a Merchant without an API Token', function () {
        it('should respond with HTTP UNAUTHORIZED', function () {
            $this
                ->withoutHeader('Authorization')
                ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                    'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
                    'name' => fake()->company,
                    'state' => fake()->randomElement(MerchantStatus::cases()),
                ])
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made with an invalid Authorization header', function () {
        it('should respond with HTTP UNAUTHORIZED', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                    'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
                ])
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to create a Merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                    'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
                    'name' => fake()->company,
                    'state' => fake()->randomElement(MerchantStatus::cases()),
                ])
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });
});
