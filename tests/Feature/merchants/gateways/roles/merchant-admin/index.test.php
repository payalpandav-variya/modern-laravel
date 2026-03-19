<?php

use App\Enums\ApiRoutes;
use App\Models\Gateway;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants/{merchant}/gateways as a MerchantAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForMerchantAdmin();

        $this->gateways = [];
        Gateway::factory()
            ->count(15)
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

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to list a gateway with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $this->merchant['id']]))
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to list a gateway for a non-associated merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $this->unrelatedMerchant['id']]))
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to list a gateway for a non-existing merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 403 Forbidden', function () {
            $nonexistentMerchantId = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $nonexistentMerchantId]))
                ->assertForbidden()
                ->assertJson([
                    'message' => 'Invalid ability provided.',
                ]);
        });
    });

    describe('When a request is made to list a Gateway for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                    'merchant' => $invalidMerchantId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to list a gateway without an API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to list a gateway with an invalid API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to list a gateway with an invalid Authorization header', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
