<?php

use App\Enums\AccountType;
use App\Enums\ApiRoutes;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\PaymentMethod;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants/{merchant}/customers/{customer}/payment_methods as a Merchant Admin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForMerchantAdmin();

        // Customer for the first merchant
        $this->customer = $this->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                Customer::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        // Customer for the second merchant
        $this->anotherCustomer = $this->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->anotherMerchant['id']]),
                Customer::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        // Create unrelated customer (not associated with merchant admin)
        $this->unrelatedCustomer = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->unrelatedMerchant['id']]),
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
            ->count(8)
            ->make([
                'customer_id' => $this->customer['id'],
                'merchant_id' => $this->merchant['id'],
            ])
            ->each(function ($paymentMethod) {
                $this->paymentMethods[] = $this->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        $paymentMethod->toArray()
                    )
                    ->assertCreated()
                    ->json('data');
            });

        // Create multiple payment methods for the another customer
        $this->anotherCustomerpaymentMethods = [];

        PaymentMethod::factory()
            ->sequence(
                ['account_type' => AccountType::Checking],
                ['account_type' => AccountType::Savings],
            )
            ->count(8)
            ->make([
                'customer_id' => $this->anotherCustomer['id'],
                'merchant_id' => $this->anotherMerchant['id'],
            ])
            ->each(function ($paymentMethod) {
                $this->anotherCustomerpaymentMethods[] = $this->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->anotherMerchant['id'],
                            'customer' => $this->anotherCustomer['id'],
                        ]),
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

        $this->anotherCustomerpaymentMethods = collect($this->anotherCustomerpaymentMethods)
            ->sortBy('created_at', descending: true)
            ->values()
            ->toArray();

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to list payment methods for a customer with no payment methods', function () {
        it('should respond with HTTP OK and an empty array', function () {
            // Create a new customer with no payment methods under merchant admin's merchant
            $newCustomer = $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                    Customer::factory()->make()->toArray()
                )
                ->assertCreated()
                ->json('data');

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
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

    describe('When a request is made to list payment methods for a customer with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP OK and a list of all payment methods ordered by latest first', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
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

    describe('When a request is made to list payment methods with a valid MerchantAdmin API Token for another Merchant', function () {
        describe('When a payment method that belongs to a customer within the same merchant', function () {
            it('should respond with HTTP OK and a list of all payment methods ordered by latest first', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->anotherCustomer['id'], // Valid customer for this merchant
                    ]))
                    ->assertOk()
                    ->assertExactJson([
                        'data' => $this->anotherCustomerpaymentMethods,
                    ]);
            });
        });

        describe('When a payment method from a different customer in the same merchant', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->customer['id'], // Different customer in the same merchant
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Customer] {$this->customer['id']}",
                    ]);
            });
        });

        describe('When a payment method belonging to a different customer in a merchant the admin has access to', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->customer['id'], // Customer from a different merchant
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Customer] {$this->customer['id']}",
                    ]);
            });
        });

        describe('When a payment method from a different merchant in the same customer', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->anotherCustomer['id'],
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Customer] {$this->anotherCustomer['id']}",
                    ]);
            });
        });
    });

    describe('When a request is made to list payment methods with a valid MerchantAdmin API Token for non-associated Merchant', function () {
        describe('When the merchant, customer, and payment method are all unassociated', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'customer' => $this->unrelatedCustomer['id'],
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                    ]);
            });
        });

        describe('When the merchant and payment method is unassociated but the customer associated', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'customer' => $this->customer['id'], // Valid customer but wrong merchant
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                    ]);
            });
        });

        describe('When the merchant and customer is unassociated but the payment method associated', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'customer' => $this->unrelatedCustomer['id'],
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                    ]);
            });
        });
    });

    describe('When a request is made to list payment methods for a non-existing merchant', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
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

    describe('When a request is made to list payment methods for a non-existing customer', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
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

    describe('When a request is made to list a payment method for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => $invalidMerchantId,
                    'customer' => $this->customer['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to list a payment method for an invalid customer id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidCustomerId = ' '.$this->customer['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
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
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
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
