<?php

use App\Enums\ApiRoutes;
use App\Models\Customer;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants/{merchant}/customers/{customer} as a MerchantAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForMerchantAdmin();

        $this->customers = [];
        Customer::factory()
            ->count(3)
            ->make()
            ->each(function ($customer) {
                $this->customers[] = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                        $customer->toArray()
                    )
                    ->assertCreated()
                    ->json('data');
            });

        $this->customer = fake()->randomElement($this->customers);

        // Create a customer for the another merchant
        $this->unrelatedMerchantCustomers = [];
        Customer::factory()
            ->count(3)
            ->make()
            ->each(function ($customer) {
                $this->unrelatedMerchantCustomers[] = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->unrelatedMerchant['id']]),
                        $customer->toArray()
                    )
                    ->assertCreated()
                    ->json('data');
            });

        $this->unrelatedMerchantCustomer = fake()->randomElement($this->unrelatedMerchantCustomers);

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to get a customer with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP OK and the customer details', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                ]))
                ->assertOk()
                ->assertJson(['data' => $this->customer]);
        });
    });

    describe('When a request is made to get a customer of non-associated merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => $this->unrelatedMerchant['id'],
                    'customer' => $this->unrelatedMerchantCustomer['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                ]);
        });
    });

    describe('When a request is made to get a customer that exists but belongs to a different merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->unrelatedMerchantCustomer['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Customer] {$this->unrelatedMerchantCustomer['id']}",
                ]);
        });
    });

    describe('When a request is made to get a non-existent customer with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $nonExistentCustomerId = Str::ulid();

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $nonExistentCustomerId,
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Customer] {$nonExistentCustomerId}",
                ]);
        });
    });

    describe('When a request is made to get a customer for a non-existing merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => 999999,
                    'customer' => $this->customer['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to get a customer for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => $invalidMerchantId,
                    'customer' => $this->customer['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a customer for an invalid customer id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidCustomerId = ' '.$this->customer['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $invalidCustomerId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a customer with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to get a customer without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to get a customer with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_CUSTOMER, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
