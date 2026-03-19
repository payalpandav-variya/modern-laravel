<?php

use App\Enums\ApiRoutes;
use App\Models\Gateway;
use Illuminate\Support\Str;

describe('PATCH /api/v1/merchants/{merchant}/gateways/{gateway} as a MerchantAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForMerchantAdmin();

        $this->gateway = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                Gateway::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        $this->unrelatedGateway = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->unrelatedMerchant['id']]), Gateway::factory()->make()->toArray())
            ->assertCreated()
            ->json('data');

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to update a gateway with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => $this->gateway['id'],
                    ]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to update a gateway for a non-associated merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'gateway' => $this->unrelatedGateway['id'],
                    ]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to update a gateway for a non-existing merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $nonexistentMerchantId = Str::ulid();
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $nonexistentMerchantId,
                        'gateway' => $this->gateway['id'],
                    ]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to update a non-existing gateway with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $nonexistentGatewayId = Str::ulid();
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => $nonexistentGatewayId,
                    ]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to update a Gateway for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, [
                    'merchant' => $invalidMerchantId,
                    'gateway' => $this->gateway['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to update a Gateway for an invalid gateway id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidGatewayId = ' '.$this->gateway['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $invalidGatewayId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to update a gateway without an API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => $this->gateway['id'],
                    ]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to update a gateway with an invalid API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $nonExistentToken = Str::random(40);
            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => $this->gateway['id'],
                    ]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to update a gateway with an invalid Authorization header', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => $this->gateway['id'],
                    ]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
