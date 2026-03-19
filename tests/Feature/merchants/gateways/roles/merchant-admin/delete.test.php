<?php

use App\Enums\ApiRoutes;
use App\Models\Gateway;
use Illuminate\Support\Str;

describe('DELETE /api/v1/merchants/{merchant}/gateways/{gateway} as a MerchantAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForMerchantAdmin();

        $this->gateways = [];
        Gateway::factory()
            ->count(3)
            ->make()
            ->each(function ($gateway) {
                $this->gateways[] = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        $gateway->toArray()
                    )
                    ->assertCreated()
                    ->json('data');
            });

        $this->gateway = fake()->randomElement($this->gateways);

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to delete a gateway with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]))
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });

        describe('But with non-existent gateway id', function () {
            it('should respond with HTTP 403 Forbidden', function () {
                $nonexistentGatewayId = Str::random(40);

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->deleteJson(route(ApiRoutes::DELETE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $nonexistentGatewayId]))
                    ->assertForbidden()
                    ->assertJson([
                        'message' => 'Invalid ability provided.',
                    ]);
            });
        });
    });

    describe('When a request is made to delete a gateway for a non-associated merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_GATEWAY, ['merchant' => $this->unrelatedMerchant['id'], 'gateway' => $this->gateway['id']]))
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to delete a gateway for a non-existing merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $nonexistentMerchantId = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_GATEWAY, ['merchant' => $nonexistentMerchantId, 'gateway' => $this->gateway['id']]))
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to delete a Gateway for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 404 not found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_GATEWAY, [
                    'merchant' => $invalidMerchantId,
                    'gateway' => $this->gateway['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to delete a Gateway for an invalid gateway id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 404 not found', function () {
            $invalidGatewayId = ' '.$this->gateway['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $invalidGatewayId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to delete a gateway without an API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->deleteJson(route(ApiRoutes::DELETE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to delete a gateway with an invalid API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->deleteJson(route(ApiRoutes::DELETE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to delete a gateway with an invalid Authorization header', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

});
