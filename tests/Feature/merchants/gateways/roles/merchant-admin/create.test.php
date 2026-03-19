<?php

use App\Enums\ApiRoutes;
use App\Models\Gateway;
use Illuminate\Support\Str;

describe('POST /api/v1/merchants/{merchant}/gateways as a MerchantAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForMerchantAdmin();

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to create a gateway with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to create a gateway for a non-associated merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->unrelatedMerchant['id']]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to create a gateway for a non-existing merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $nonexistentMerchantId = Str::random(40);
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $nonexistentMerchantId]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to create a Gateway for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 404 Not found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(route(ApiRoutes::CREATE_GATEWAY, [
                    'merchant' => $invalidMerchantId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to create a gateway without an API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to create a gateway with an invalid API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $nonExistentToken = Str::random(40);
            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to create a gateway with an invalid Authorization header', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
