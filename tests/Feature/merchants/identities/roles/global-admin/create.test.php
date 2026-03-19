<?php

use App\Enums\ApiRoutes;
use Illuminate\Support\Str;

describe('POST /api/v1/merchants/users', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForGlobalSuperAdmin();

        $this->merchantResponses = [$this->merchant, $this->anotherMerchant];

        // Clear the authentication guards to ensure each test is isolated
        // after making authenticated requests in setup.
        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to associate a MerchantAdmin with a Merchant with a valid GlobalsuperAdmin API Token', function () {
        it('should respond with HTTP OK and the newly created user', function () {
            $merchant = fake()->randomElement($this->merchantResponses);

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                    'user_id' => $this->merchantAdmin['id'],
                    'merchant_id' => $merchant['id'],
                ])
                ->assertOk()
                ->assertExactJson([
                    'data' => [
                        'user' => [
                            'id' => $this->merchantAdmin['id'],
                            'role' => $this->merchantAdmin['role'],
                            'created_at' => $this->merchantAdmin['created_at'],
                            'updated_at' => $this->merchantAdmin['updated_at'],
                        ],
                        'merchant' => $merchant,
                    ],
                ]);
        });

        describe('But without a merchant_id', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                        'user_id' => $this->merchantAdmin['id'],
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The merchant id field is required.']);
            });
        });

        describe('But with an empty merchant_id', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                        'user_id' => $this->merchantAdmin['id'],
                        'merchant_id' => '',
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The merchant id field is required.']);
            });
        });

        describe('But with the id of a merchant that does not exist', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                        'user_id' => $this->merchantAdmin['id'],
                        'merchant_id' => Str::ulid(),
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The selected merchant id is invalid.']);
            });
        });

        describe('But without an user_id', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $merchant = fake()->randomElement($this->merchantResponses);

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                        'merchant_id' => $merchant['id'],
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The user id field is required.']);
            });
        });

        describe('But with an empty user_id', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $merchant = fake()->randomElement($this->merchantResponses);
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                        'user_id' => '',
                        'merchant_id' => $merchant['id'],
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The user id field is required.']);
            });
        });

        describe('But with the id of an user that does not exist', function () {
            it('should respond with HTTP 422 and a validation error', function () {
                $merchant = fake()->randomElement($this->merchantResponses);

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                        'user_id' => Str::ulid(),
                        'merchant_id' => $merchant['id'],
                    ])
                    ->assertUnprocessable()
                    ->assertJson(['message' => 'The selected user id is invalid.']);
            });
        });

        describe('But when the user is already associated with the merchant', function () {
            it('should respond with HTTP OK and return the existing association', function () {
                $merchant = fake()->randomElement($this->merchantResponses);

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                        'user_id' => $this->merchantAdmin['id'],
                        'merchant_id' => $merchant['id'],
                    ])
                    ->assertOk();

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                        'user_id' => $this->merchantAdmin['id'],
                        'merchant_id' => $merchant['id'],
                    ])
                    ->assertOk()
                    ->assertExactJson([
                        'data' => [
                            'user' => [
                                'id' => $this->merchantAdmin['id'],
                                'role' => $this->merchantAdmin['role'],
                                'created_at' => $this->merchantAdmin['created_at'],
                                'updated_at' => $this->merchantAdmin['updated_at'],
                            ],
                            'merchant' => $merchant,
                        ],
                    ]);
            });
        });
    });

    describe('When a request is made without an API Token', function () {
        it('should respond with HTTP UNAUTHORIZED', function () {
            $merchant = fake()->randomElement($this->merchantResponses);

            $this
                ->withoutHeader('Authorization')
                ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                    'user_id' => $this->merchantAdmin['id'],
                    'merchant_id' => $merchant['id'],
                ])
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made with an invalid Authorization header', function () {
        it('should respond with HTTP UNAUTHORIZED', function () {
            $merchant = fake()->randomElement($this->merchantResponses);

            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                    'user_id' => $this->merchantAdmin['id'],
                    'merchant_id' => $merchant['id'],
                ])
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to associate a MerchantAdmin with a Merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403', function () {
            $merchant = fake()->randomElement($this->merchantResponses);

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                    'user_id' => $this->merchantAdmin['id'],
                    'merchant_id' => $merchant['id'],
                ])
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });
});
