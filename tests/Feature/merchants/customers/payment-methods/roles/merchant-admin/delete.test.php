<?php

use App\Enums\AccountType;
use App\Enums\ApiRoutes;
use App\Models\Customer;
use App\Models\Gateway;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use Illuminate\Support\Str;

describe('DELETE /api/v1/merchants/{merchant}/customers/{customer}/payment_methods/{payment_method} as a MerchantAdmin', function () {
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

    describe('When a request is made to delete a payment method with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 204 No Content and delete the payment method', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNoContent();
        });

        it('should not show in the customer\'s payment method list after deletion', function () {
            // Delete the payment method via API
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNoContent();

            // Fetch the customer's payment methods
            $paymentMethods = $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_PAYMENT_METHODS, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                ]))
                ->assertOk();

            // Assert the deleted payment method is not in the list
            $paymentMethodIds = collect($paymentMethods->json('data'))
                ->pluck('id')
                ->toArray();
            $this->assertNotContains($this->paymentMethod['id'], $paymentMethodIds);
        });

    });

    describe('Transactions with deleted payment methods', function () {
        beforeEach(function () {
            // Create gateway
            $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                    Gateway::factory()->active()->make(['merchant_id' => $this->merchant['id']])->toArray()
                )
                ->assertCreated();
        });

        it('deletes the payment method without affecting existing transactions', function () {
            // Create a transaction using the payment method
            $transactionPayload = Transaction::factory()->credit()->make([
                'payment_method_id' => $this->paymentMethod['id'],
            ]);

            $transaction = $this->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_TRANSACTION, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->customer['id'],
                    ]),
                    [
                        'amount' => $transactionPayload->amount,
                        'transaction_type' => $transactionPayload->transaction_type,
                        'payment_method' => ['id' => $this->paymentMethod['id']],
                    ]
                )
                ->assertCreated()
                ->json('data');

            // Delete the payment method
            $this->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNoContent();

            // Transaction should still exist and remain unchanged
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $transaction['id'],
                ]))
                ->assertOk()
                ->assertJson([
                    'data' => [
                        'id' => $transaction['id'],
                        'amount' => $transaction['amount'],
                        'currency' => $transaction['currency'],
                        'transaction_type' => $transaction['transaction_type'],
                        'created_at' => $transaction['created_at'],
                        'updated_at' => $transaction['updated_at'],
                        'transaction_state' => [
                            'state' => $transaction['transaction_state']['state'],
                            'message' => $transaction['transaction_state']['message'],
                        ],
                    ],
                ]);
        });

        it('does not allow creating a transaction with a deleted payment method', function () {
            // Delete the payment method
            $this->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNoContent();

            // Attempt to create a transaction using the deleted payment method
            // Create a transaction using the payment method
            $transactionPayload = Transaction::factory()->credit()->make([
                'payment_method_id' => $this->paymentMethod['id'],
            ]);

            $this->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_TRANSACTION, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->customer['id'],
                    ]),
                    [
                        'amount' => $transactionPayload->amount,
                        'transaction_type' => $transactionPayload->transaction_type,
                        'payment_method' => ['id' => $this->paymentMethod['id']],
                    ]
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => 'Payment method not found or not linked to this customer.',
                ]);
        });
    });

    describe('When a request is made to delete an already deleted payment method', function () {
        it('should respond with HTTP 404 Not Found', function () {
            // First deletion
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNoContent();

            // Attempt to delete again
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [PaymentMethod] {$this->paymentMethod['id']}",
                ]);
        });
    });

    describe('When a request is made to delete a payment method with a valid MerchantAdmin API Token for another Merchant', function () {
        describe('When a payment method that belongs to a customer within the same merchant', function () {
            it('should respond with HTTP 204 No Content and delete the payment method', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->anotherCustomer['id'], // Valid customer for this merchant
                        'payment_method' => $this->anotherCustomerPaymentMethod['id'], // Valid payment method
                    ]))
                    ->assertNoContent();
            });
        });

        describe('When a payment method from a different customer in the same merchant', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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
                    ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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
                    ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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

    describe('When a request is made to delete a payment method with a valid MerchantAdmin API Token for non-associated Merchant', function () {
        describe('When the merchant, customer, and payment method are all unassociated', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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
                    ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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
                    ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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

    describe('When a request is made for a payment method associated with same customer but different merchant', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $this->anotherMerchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Customer] {$this->customer['id']}",
                ]);
        });
    });

    describe('When a request is made to delete a non-existent payment method', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $nonExistentPaymentMethodId = Str::ulid();

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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

    describe('When a request is made to delete a payment method for a non-existing merchant', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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

    describe('When a request is made to delete a payment method for a non-existing customer', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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

    describe('When a request is made to delete a payment method for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $invalidMerchantId,
                    'customer' => $this->customer['id'],
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to delete a payment method for an invalid customer id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidCustomerId = ' '.$this->customer['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $invalidCustomerId,
                    'payment_method' => $this->paymentMethod['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to delete a payment method for an invalid payment method id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidPaymentMethodId = ' '.$this->paymentMethod['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'payment_method' => $invalidPaymentMethodId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to delete a payment method with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized and not delete the payment method', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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

    describe('When a request is made to delete a payment method without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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

    describe('When a request is made to delete a payment method with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->deleteJson(route(ApiRoutes::DELETE_PAYMENT_METHOD, [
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
