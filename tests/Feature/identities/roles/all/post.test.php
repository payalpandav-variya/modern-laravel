<?php

use App\Enums\ApiRoutes;
use App\Enums\UserRole;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;

describe('POST /api/v1/users', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        // Clear the authentication guards to ensure each test is isolated
        // after making authenticated requests in setup.
        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to create a GlobalSuperAdmin with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP OK and the newly created GlobalSuperAdmin', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::USERS), [
                    'role' => UserRole::GlobalSuperAdmin,
                ])
                ->assertOk()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', fn ($id) => Str::isUlid($id))
                    ->where('role', UserRole::GlobalSuperAdmin)
                    ->where('api_key', fn ($key) => Str::of($key)->isNotEmpty())
                    ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                ));
        });
    });

    describe('When a request is made to create a MerchantAdmin with a valid GlobalsuperAdmin API Token', function () {
        it('should respond with HTTP OK and the newly created user', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::USERS), [
                    'role' => UserRole::MerchantAdmin,
                ])
                ->assertOk()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', fn ($id) => Str::isUlid($id))
                    ->where('role', UserRole::MerchantAdmin)
                    ->where('api_key', fn ($key) => Str::of($key)->isNotEmpty())
                    ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                ));
        });
    });

    describe('When a request is made to create a GlobalSuperAdmin with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(route(ApiRoutes::USERS), [
                    'role' => UserRole::GlobalSuperAdmin,
                ])
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to create a user', function () {
        describe('With an invalid role property', function () {
            it('should return validation error when role is invalid', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::USERS), [
                        'role' => fake()->word(),
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The selected role is invalid.',
                        'errors' => [
                            'role' => ['The selected role is invalid.'],
                        ],
                    ]);
            });
        });

        describe('Without a role property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::USERS), [])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The role field is required.',
                        'errors' => [
                            'role' => ['The role field is required.'],
                        ],
                    ]);
            });
        });
    });

    describe('When a request is made to create a MerchantAdmin with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(route(ApiRoutes::USERS), [
                    'role' => UserRole::MerchantAdmin,
                ])
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made without an API Token', function () {
        it('should respond with HTTP UNAUTHORIZED and the user', function () {
            $this
                ->withoutHeader('Authorization')
                ->postJson(route(ApiRoutes::USERS), [
                    'role' => UserRole::MerchantAdmin,
                ])
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made with an invalid Authorization header', function () {
        it('should respond with HTTP UNAUTHORIZED and the user', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::USERS), [
                    'role' => UserRole::MerchantAdmin,
                ])
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
