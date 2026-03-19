<?php

use App\Enums\ApiRoutes;
use Illuminate\Support\Str;

describe('GET /merchants/{merchant} as Merchant Admin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();

        $merchants = fake()->randomElements($this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->getJson(route(ApiRoutes::LIST_MERCHANTS))
            ->assertOk()
            ->json('data'), 2);

        $this->merchant = $merchants[0];
        $this->anotherMerchant = $merchants[1];

        $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                'merchant_id' => $this->merchant['id'],
                'user_id' => $this->merchantAdmin['id'],
            ])
            ->assertOk();

        // Clear the authentication guards to ensure each test is isolated
        // after making authenticated requests in setup.
        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to get an existing merchant that is associated with the current Merchant Admin API Token', function () {
        it('should respond with HTTP OK and a the merchant', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_MERCHANT, ['merchant' => $this->merchant['id']]))
                ->assertOk()
                ->assertExactJson(['data' => $this->merchant]);
        });
    });

    describe('When a request is made to get an existing merchant that is not associated with the current Merchant Admin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_MERCHANT, ['merchant' => $this->anotherMerchant['id']]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] '.$this->anotherMerchant['id'],
                ]);
        });
    });

    describe('When a request is made to get a non-existing merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_MERCHANT, ['merchant' => 999999]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to get a merchant with an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_MERCHANT, [
                    'merchant' => $invalidMerchantId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get an existing merchant with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::SHOW_MERCHANT, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to get an existing merchant without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->getJson(route(ApiRoutes::SHOW_MERCHANT, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to fetch all the merchants with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_MERCHANT, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
