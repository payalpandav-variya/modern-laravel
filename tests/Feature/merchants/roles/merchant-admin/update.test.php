<?php

use App\Enums\ApiRoutes;
use App\Enums\MerchantStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;

describe('PATCH /merchants/{merchant} as Merchant Admin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForMerchantAdmin();

        // Clear the authentication guards to ensure each test is isolated
        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to update a Merchant with a Merchant Admin API Token', function () {
        it('should respond with a HTTP OK and the updated merchant', function () {
            $newClientId = 'APG-'.fake()->unique()->numerify(str_repeat('#', 5));
            $newName = generateValidText();
            $newState = fake()->randomElement(array_filter(MerchantStatus::cases(), fn ($s) => $s !== $this->merchant['state']));

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                    'client_id' => $newClientId,
                    'name' => $newName,
                    'state' => $newState,
                ])
                ->assertOk()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', $this->merchant['id'])
                    ->where('client_id', $newClientId)
                    ->where('name', $newName)
                    ->where('state', $newState->value)
                    ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                ));
        });

        describe('When updating only the client_id', function () {
            it('should update only client_id and respond with HTTP OK', function () {
                $newClientId = 'APG-'.fake()->unique()->numerify(str_repeat('#', 5));

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'client_id' => $newClientId,
                    ])
                    ->assertOk()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', $this->merchant['id'])
                        ->where('client_id', $newClientId)
                        ->where('name', $this->merchant['name'])
                        ->where('state', $this->merchant['state'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ));
            });
        });

        describe('When updating only the name', function () {
            it('should update name and respond with HTTP OK', function () {
                $newName = fake()->word;

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'name' => $newName,
                    ])
                    ->assertOk()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', $this->merchant['id'])
                        ->where('client_id', $this->merchant['client_id'])
                        ->where('name', $newName)
                        ->where('state', $this->merchant['state'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ));
            });
        });

        describe('When updating only the state', function () {
            it('should update the state and respond with HTTP OK', function () {
                $newState = fake()->randomElement(array_filter(MerchantStatus::cases(), fn ($s) => $s !== $this->merchant['state']));

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'state' => $newState,
                    ])
                    ->assertOk()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', $this->merchant['id'])
                        ->where('client_id', $this->merchant['client_id'])
                        ->where('name', $this->merchant['name'])
                        ->where('state', $newState->value)
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ));
            });
        });

    });

    describe('Validation errors', function () {
        describe('Without a name', function () {
            it('should respond with HTTP 422', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'name' => '',
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The name field must be a string. (and 1 more error)']);
            });
        });

        describe('With a name longer than 250 characters', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $name = fake()->lexify(str_repeat('?', 251));

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'name' => $name,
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
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'name' => $name,
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'Name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
                    ]);
            });
        });

        describe('Without a state', function () {
            it('should respond with HTTP 422', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'state' => '',
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The selected state is invalid.']);
            });
        });

        describe('With invalid state', function () {
            it('should respond with HTTP 422', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'state' => fake()->word(),
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The selected state is invalid.']);
            });
        });

        describe('With a client_id longer than 12 characters', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $client_id = 'APG-'.fake()->unique()->numerify(str_repeat('#', 15));

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'client_id' => $client_id,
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
                        ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                        ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                            'client_id' => $clientId,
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
                // Create another merchant to cause a duplicate
                $existingMerchant = $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_MERCHANT), [
                        'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
                        'name' => fake()->word,
                        'state' => fake()->randomElement(MerchantStatus::cases()),
                    ])
                    ->assertCreated()
                    ->json('data');

                // Try to update the first merchant with the duplicate client_id
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                        'client_id' => $existingMerchant['client_id'],
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The client id has already been taken.',
                    ]);
            });
        });
    });

    describe('When a request is made to update a merchant that is not associated with the current Merchant Admin', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->unrelatedMerchant['id']]), [
                    'state' => MerchantStatus::Inactive->value,
                ])
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] '.$this->unrelatedMerchant['id'],
                ]);
        });
    });

    describe('When a request is made to update a merchant with an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, [
                    'merchant' => $invalidMerchantId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to update a merchant with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                    'state' => fake()->word(),
                ])
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to update a merchant without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]), [
                    'state' => fake()->word(),
                ])
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->patchJson(route(ApiRoutes::UPDATE_MERCHANT, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
