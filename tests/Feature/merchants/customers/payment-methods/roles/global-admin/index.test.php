<?php

use App\Enums\AccountType;
use App\Enums\ApiRoutes;
use App\Models\Customer;
use App\Models\PaymentMethod;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants/{merchant}/customers/{customer}/payment_methods as a GlobalSuperAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantsForGlobalSuperAdmin();

        $this->customer = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                Customer::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        $this->anotherCustomer = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->anotherMerchant['id']]),
                Customer::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        // Create multiple payment methods for the customer
        $this->paymentMethods = [];

        PaymentMethod::factory()
            ->sequence(
                ['account_type' => AccountType::Checking],
                ['account_type' => AccountType::Savings],
            )
            ->count(10)
            ->make([
                'customer_id' => $this->customer['id'],
                'merchant_id' => $this->merchant['id'],
            ])
            ->each(function ($paymentMethod) {
                $this->paymentMethods[] = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                        $paymentMethod->toArray()
                    )
                    ->assertCreated()
                    ->json('data');
            });

        // Reverse to match latest() ordering (newest first)
        $this->paymentMethods = collect($this->paymentMethods)
            ->sortBy('created_at', descending: true)
            ->values()
            ->toArray();

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to list payment methods for a customer with no payment methods', function () {
        it('should respond with HTTP OK and an empty array', function () {
            // Create a new customer with no payment methods
            $newCustomer = $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                    Customer::factory()->make()->toArray()
                )
                ->assertCreated()
                ->json('data');

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $newCustomer['id'],
                ]))
                ->assertOk()
                ->assertExactJson([
                    'data' => [],
                ]);
        });
    });

    describe('When a request is made to list payment methods for a customer with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP OK and a list of all payment methods ordered by latest first', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                ]))
                ->assertOk()
                ->assertExactJson([
                    'data' => $this->paymentMethods,
                ]);
        });
    });

    describe('When a request is made to list a payment method for a non-existing merchant with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => 999999,
                    'customer' => $this->customer['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to list a payment method for a non-existing customer with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => $this->merchant['id'],
                    'customer' => 999999,
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Customer] 999999',
                ]);
        });
    });

    describe('When a request is made to list a payment method with a customer that does not belong to the merchant', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(
                    route(ApiRoutes::LIST_PAYMENT_METHODS, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->customer['id'],
                    ]),
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Customer] '.$this->customer['id'],
                ]);
        });
    });

    describe('When a request is made with a merchant that does not belong to the customer', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(
                    route(ApiRoutes::LIST_PAYMENT_METHODS, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->anotherCustomer['id'],
                    ]),
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Customer] '.$this->anotherCustomer['id'],
                ]);
        });
    });

    describe('When a request is made to list a payment method for an invalid merchant id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => $invalidMerchantId,
                    'customer' => $this->customer['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to list a payment method for an invalid customer id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidCustomerId = ' '.$this->customer['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $invalidCustomerId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to list a payment method with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);
            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });

    });

    describe('When a request is made to list a payment method without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to list a payment method with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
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
