<?php

use App\Enums\ApiRoutes;
use App\Models\Customer;
use App\Models\Gateway;
use App\Models\Merchant;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants/{merchant}/customers/{customer}/transactions/{transaction} as a MerchantAdmin', function () {
    beforeEach(function () {
        $this->globalSuperAdmin = User::factory()->globalSuperAdmin()->withApiKey()->create();

        // Create MerchantAdmin
        $this->merchantAdmin = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(route(ApiRoutes::USERS), [
                'client_id' => 'APG-'.fake()->unique()->numerify(str_repeat('#', 5)),
                'role' => 'MerchantAdmin',
            ])
            ->assertOk()
            ->json('data');

        $this->merchant = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_MERCHANT),
                Merchant::factory()->make()->toArray())
            ->assertCreated()
            ->json('data');

        $this->anotherMerchant = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_MERCHANT),
                Merchant::factory()->make()->toArray())
            ->assertCreated()
            ->json('data');

        $this->unrelatedMerchant = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_MERCHANT),
                Merchant::factory()->make()->toArray())
            ->assertCreated()
            ->json('data');

        // Associate merchant admin with first two merchants
        foreach ([$this->merchant, $this->anotherMerchant] as $merchant) {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::MERCHANT_USERS), [
                    'merchant_id' => $merchant['id'],
                    'user_id' => $this->merchantAdmin['id'],
                ])
                ->assertOk();
        }

        // Create customers
        $this->customer = $this
            ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), Customer::factory()->make()->toArray())
            ->assertCreated()
            ->json('data');

        $this->anotherCustomer = $this
            ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->anotherMerchant['id']]), Customer::factory()->make()->toArray())
            ->assertCreated()
            ->json('data');

        $this->unrelatedCustomer = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->unrelatedMerchant['id']]), Customer::factory()->make()->toArray())
            ->assertCreated()
            ->json('data');

        foreach ([$this->merchant, $this->anotherMerchant, $this->unrelatedMerchant] as $merchant) {
            $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $merchant['id']]),
                    Gateway::factory()->active()->make(['merchant_id' => $merchant['id']])->toArray())
                ->assertCreated();
        }

        // Create a single transaction per customer
        $paymentMethod = PaymentMethod::factory()->checking()->make();
        $transactionData = Transaction::factory()->credit()->make();
        $this->transactionRequest = [
            'amount' => $transactionData->amount,
            'transaction_type' => $transactionData->transaction_type,
            'payment_method' => [
                'payment_type' => $paymentMethod->payment_type,
                'account_type' => $paymentMethod->account_type,
                'account_number' => $paymentMethod->account_number,
                'routing_number' => $paymentMethod->routing_number,
            ],
        ];

        $this->transaction = $this
            ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
            ->postJson(route(ApiRoutes::CREATE_TRANSACTION, [
                'merchant' => $this->merchant['id'],
                'customer' => $this->customer['id'],
            ]), $this->transactionRequest)
            ->assertCreated()
            ->json('data');

        $this->anotherCustomerTransaction = $this
            ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
            ->postJson(route(ApiRoutes::CREATE_TRANSACTION, [
                'merchant' => $this->anotherMerchant['id'],
                'customer' => $this->anotherCustomer['id'],
            ]), $this->transactionRequest)
            ->assertCreated()
            ->json('data');

        $this->unrelatedTransaction = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(route(ApiRoutes::CREATE_TRANSACTION, [
                'merchant' => $this->unrelatedMerchant['id'],
                'customer' => $this->unrelatedCustomer['id'],
            ]), $this->transactionRequest)
            ->assertCreated()
            ->json('data');

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to get a transaction with a valid MerchantAdmin API Token for their own merchant', function () {
        it('should respond with HTTP OK and transaction details', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertOk()
                ->assertJson(['data' => [
                    'id' => $this->transaction['id'],
                    'amount' => $this->transaction['amount'],
                    'currency' => $this->transaction['currency'],
                    'transaction_type' => $this->transaction['transaction_type'],
                    'created_at' => $this->transaction['created_at'],
                    'updated_at' => $this->transaction['updated_at'],
                    'transaction_state' => [
                        'state' => $this->transaction['transaction_state']['state'],
                        'message' => $this->transaction['transaction_state']['message'],
                    ],
                ]]);
        });
    });

    describe('When a request is made to get a transaction with a valid MerchantAdmin API Token for another Merchant', function () {
        describe('When a transaction that belongs to a customer within the same merchant', function () {
            it('should respond with HTTP OK', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->anotherCustomer['id'],
                        'transaction' => $this->anotherCustomerTransaction['id'],
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => [
                        'id' => $this->anotherCustomerTransaction['id'],
                        'amount' => $this->anotherCustomerTransaction['amount'],
                        'currency' => $this->anotherCustomerTransaction['currency'],
                        'transaction_type' => $this->anotherCustomerTransaction['transaction_type'],
                        'created_at' => $this->anotherCustomerTransaction['created_at'],
                        'updated_at' => $this->anotherCustomerTransaction['updated_at'],
                        'transaction_state' => [
                            'state' => $this->anotherCustomerTransaction['transaction_state']['state'],
                            'message' => $this->anotherCustomerTransaction['transaction_state']['message'],
                        ],
                    ]]);
            });
        });

        describe('When the transaction belongs to a different customer in that merchant', function () {
            it('should respond with HTTP 404', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->customer['id'],
                        'transaction' => $this->anotherCustomerTransaction['id'],
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Customer] {$this->customer['id']}",
                    ]);
            });
        });

        describe('When a transaction belonging to a different customer in a merchant the admin has access to', function () {
            it('should respond with HTTP 404', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->customer['id'], // Customer from a different merchant
                        'transaction' => $this->transaction['id'],
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Customer] {$this->customer['id']}",
                    ]);
            });
        });

        describe('When a transaction from a different merchant in the same customer', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->anotherCustomer['id'],
                        'transaction' => $this->anotherCustomerTransaction['id'],
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Customer] {$this->anotherCustomer['id']}",
                    ]);
            });
        });
    });

    describe('When a request is made to get a transaction with a valid MerchantAdmin API Token for non-associated Merchant', function () {
        describe('When the merchant, customer, and transaction are all unassociated', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'customer' => $this->unrelatedCustomer['id'],
                        'transaction' => $this->unrelatedTransaction['id'],
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                    ]);
            });
        });

        describe('When the merchant and transaction is unassociated but the customer associated', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'customer' => $this->customer['id'], // Valid customer but wrong merchant
                        'transaction' => $this->unrelatedTransaction['id'],
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                    ]);
            });
        });

        describe('When the merchant and customer is unassociated but the transaction associated', function () {
            it('should respond with HTTP 404 Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                        'merchant' => $this->unrelatedMerchant['id'],
                        'customer' => $this->unrelatedCustomer['id'],
                        'transaction' => $this->transaction['id'], // Valid transaction but wrong merchant
                    ]))
                    ->assertNotFound()
                    ->assertJson([
                        'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                    ]);
            });
        });
    });

    describe('When a request is made to get a non-existent transaction with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $nonExistentTransactionId = Str::ulid();

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $nonExistentTransactionId,
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Transaction] {$nonExistentTransactionId}",
                ]);
        });
    });

    describe('When a request is made to get a transaction for a non-existing merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => 999999,
                    'customer' => $this->customer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to get a transaction for a non-existing customer with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => 999999,
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Customer] 999999',
                ]);
        });
    });

    describe('When a request is made to get a customer for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $invalidMerchantId,
                    'customer' => $this->customer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a customer for an invalid customer id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidCustomerId = ' '.$this->customer['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $invalidCustomerId,
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a customer for an invalid transaction id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidTransactionId = ' '.$this->transaction['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $invalidTransactionId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a transaction with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to get a transaction without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to get a transaction with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
