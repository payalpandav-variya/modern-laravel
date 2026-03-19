<?php

use App\Enums\ApiRoutes;
use App\Models\Gateway;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants/{merchant}/gateways/{gateway} as a GlobalSuperAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantsForGlobalSuperAdmin();

        $this->gateways = [];
        Gateway::factory()
            ->count(3)
            ->make()
            ->each(function ($gateway) {
                $gatewayData = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        $gateway->toArray()
                    )
                    ->assertCreated()
                    ->json('data');

                $gatewayData['deleted_at'] = null;
                $this->gateways[] = $gatewayData;
            });

        $this->gateway = fake()->randomElement($this->gateways);

        // Create a gateway for the another merchant
        $this->anotherMerchantGateways = [];
        Gateway::factory()
            ->count(3)
            ->make()
            ->each(function ($gateway) {
                $this->anotherMerchantGateways[] = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->anotherMerchant['id']]),
                        $gateway->toArray()
                    )
                    ->assertCreated()
                    ->json('data');
            });

        $this->anotherMerchantGateway = fake()->randomElement($this->anotherMerchantGateways);

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to get a gateway with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP OK and the gateway details', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $this->gateway['id'],
                ]))
                ->assertOk()
                ->assertExactJson(['data' => $this->gateway]);
        });
    });

    describe('When a request is made to get a gateway that exists but belongs to a different merchant with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $this->anotherMerchantGateway['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Gateway] {$this->anotherMerchantGateway['id']}",
                ]);
        });
    });

    describe('When a request is made to get a non-existent gateway with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $nonExistentGatewayId = Str::ulid();

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $nonExistentGatewayId,
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Gateway] {$nonExistentGatewayId}",
                ]);
        });
    });

    describe('When a request is made to get a Gateway for a non-existing merchant with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_GATEWAY, [
                    'merchant' => 999999,
                    'gateway' => $this->gateway['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to get a Gateway for an invalid merchant id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_GATEWAY, [
                    'merchant' => $invalidMerchantId,
                    'gateway' => $this->gateway['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a Gateway for an invalid gateway id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidGatewayId = ' '.$this->gateway['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $invalidGatewayId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a Gateway with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::SHOW_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $this->gateway['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to get a Gateway without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->getJson(route(ApiRoutes::SHOW_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $this->gateway['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to get a Gateway with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $this->gateway['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
