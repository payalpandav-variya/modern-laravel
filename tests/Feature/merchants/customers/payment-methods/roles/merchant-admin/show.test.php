<?php

use App\Enums\AccountType;
use App\Enums\ApiRoutes;
use App\Models\Customer;
use App\Models\PaymentMethod;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants/{merchant}/customers/{customer}/payment_methods/{payment_method} as a MerchantAdmin', function () {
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

        // Reverse to match latest() ordering (newest first)
        $this->paymentMethods = collect($this->paymentMethods)
            ->sortBy('created_at', descending: true)
            ->values()
            ->toArray();

        $this->paymentMethod = $this->paymentMethods[0];

        // Create payment method for another customer (same merchant admin)
        $this->anotherCustomerPaymentMethod = $this
            ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
            ->postJson(
                route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                    'merchant' => $this->anotherMerchant['id'],
                    'customer' => $this->anotherCustomer['id'],
                ]),
                PaymentMethod::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        // Create unrelated payment method (not accessible by merchant admin)
        $this->unrelatedPaymentMethod = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                    'merchant' => $this->unrelatedMerchant['id'],
                    'customer' => $this->unrelatedCustomer['id'],
                ]),
                PaymentMethod::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to get a payment method with a valid MerchantAdmin API Token for their own merchant', function () {
        it('should respond with HTTP OK and the payment method details', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertOk()
                ->assertExactJson(['data' => $this->paymentMethod]);
        });

        it('should not expose sensitive account_number and routing_number fields', function () {
            $expectedPaymentMethod = collect($this->paymentMethod)
                ->except(['account_number', 'routing_number'])
                ->toArray();

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertOk()
                ->assertExactJson([
                    'data' => $expectedPaymentMethod,
                ]);
        });
    });

    describe('When a request is made to get a payment method with a valid MerchantAdmin API Token for another Merchant', function () {
        describe('When a payment method that belongs to a customer within the same merchant', function () {
            it('should respond with HTTP OK and the payment method details', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->anotherCustomer['id'], // Valid customer for this merchant
                        'payment_method' => $this->anotherCustomerPaymentMethod['id'], // Valid payment method
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => $this->anotherCustomerPaymentMethod]);
            });
        });

        describe('When a payment method from a different customer in the same merchant', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->customer['id'], // Different customer in the same merchant
                        'payment_method' => $this->anotherCustomerPaymentMethod['id'], // Payment method of another customer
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
                    ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->customer['id'], // Customer from a different merchant
                        'payment_method' => $this->paymentMethod['id'],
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
                    ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->anotherCustomer['id'],
                        'payment_method' => $this->anotherCustomerPaymentMethod['id'],
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Customer] {$this->anotherCustomer['id']}",
                    ]);
            });
        });
    });

    describe('When a request is made to get a payment method with a valid MerchantAdmin API Token for non-associated Merchant', function () {
        describe('When the merchant, customer, and payment method are all unassociated', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'customer' => $this->unrelatedCustomer['id'],
                        'payment_method' => $this->unrelatedPaymentMethod['id'],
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
                    ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'customer' => $this->customer['id'], // Valid customer but wrong merchant
                        'payment_method' => $this->unrelatedPaymentMethod['id'],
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
                    ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'customer' => $this->unrelatedCustomer['id'],
                        'payment_method' => $this->paymentMethod['id'], // Valid payment method but wrong merchant
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                    ]);
            });
        });
    });

    describe('When a request is made to get a non-existent payment method with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $nonExistentPaymentMethodId = Str::ulid();

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $nonExistentPaymentMethodId,
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [PaymentMethod] {$nonExistentPaymentMethodId}",
                ]);
        });
    });

    describe('When a request is made to get a payment method for a non-existing merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => 999999,
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to get a payment method for a non-existing customer with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => 999999,
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Customer] 999999',
                ]);
        });
    });

    describe('When a request is made to get a payment method for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $invalidMerchantId,
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a payment method for an invalid customer id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidCustomerId = ' '.$this->customer['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $invalidCustomerId,
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a payment method for an invalid payment method id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidPaymentMethodId = ' '.$this->paymentMethod['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $invalidPaymentMethodId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a payment method with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to get a payment method without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to get a payment method with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

});
