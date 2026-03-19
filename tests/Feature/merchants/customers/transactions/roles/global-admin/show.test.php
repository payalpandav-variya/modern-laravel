<?php

use App\Enums\ApiRoutes;
use App\Models\Customer;
use App\Models\Gateway;
use App\Models\Merchant;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants/{merchant}/customers/{customer}/transactions/{transaction} as a GlobalSuperAdmin', function () {
    beforeEach(function () {
        $this->globalSuperAdmin = User::factory()->globalSuperAdmin()->withApiKey()->create();

        $this->merchant = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_MERCHANT),
                Merchant::factory()
                    ->make()
                    ->toArray()
            )
            ->assertCreated()
            ->json('data');

        $this->anotherMerchant = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_MERCHANT),
                Merchant::factory()
                    ->make()
                    ->toArray()
            )
            ->assertCreated()
            ->json('data');

        // Create customer for the first merchant
        $this->customer = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                Customer::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        // Create customer for another merchant
        $this->anotherCustomer = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->anotherMerchant['id']]),
                Customer::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        // Create gateways for merchants
        foreach ([$this->merchant, $this->anotherMerchant] as $merchant) {
            $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
                ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $merchant['id']]), Gateway::factory()->active()->make([
                    'merchant_id' => $merchant['id'],
                ])->toArray())
                ->assertCreated();
        }

        // Prepare a sample payment method and transaction payload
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

        // Create transactions for the first customer
        $this->transactions = collect(range(1, 3))->map(function () {
            return $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_TRANSACTION, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->customer['id'],
                    ]),
                    $this->transactionRequest
                )
                ->assertCreated()
                ->json('data');
        })->toArray();

        // Create transactions for the first customer
        $this->anotherCustomerTransactions = collect(range(1, 3))->map(function () {
            return $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_TRANSACTION, [
                        'merchant' => $this->anotherMerchant['id'],
                        'customer' => $this->anotherCustomer['id'],
                    ]),
                    $this->transactionRequest
                )
                ->assertCreated()
                ->json('data');
        })->toArray();

        $this->transaction = fake()->randomElement($this->transactions);
        $this->anotherCustomerTransaction = fake()->randomElement($this->anotherCustomerTransactions);

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to get a transaction with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP OK and the transaction details', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertOk()
                ->assertJson([
                    'data' => [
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
                    ],
                ]);
        });
    });

    describe('When a request is made to get a transaction that exists but belongs to a different customer and merchant', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $this->anotherCustomerTransaction['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Transaction] {$this->anotherCustomerTransaction['id']}",
                ]);
        });
    });

    describe('When a request is made for a transaction associated with same merchant but different customer', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $this->anotherCustomer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Customer] {$this->anotherCustomer['id']}",
                ]);
        });
    });

    describe('When a request is made for a transaction associated with same customer but different merchant', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->anotherMerchant['id'],
                    'customer' => $this->customer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Customer] {$this->customer['id']}",
                ]);
        });
    });

    describe('When a request is made to get a non-existent transaction', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $nonExistentTransactionId = Str::ulid();

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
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

    describe('When a request is made to get a transaction for a non-existing merchant', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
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

    describe('When a request is made to get a transaction for a non-existing customer', function () {
        it('should respond with HTTP 404 Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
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

    describe('When a request is made to get a transaction for an invalid merchant id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $invalidMerchantId,
                    'customer' => $this->customer['id'],
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a transaction for an invalid customer id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidCustomerId = ' '.$this->customer['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::SHOW_TRANSACTION, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $invalidCustomerId,
                    'transaction' => $this->transaction['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to get a customer for a invalid transaction id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidTransactionId = ' '.$this->transaction['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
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
            $invalidToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$invalidToken}")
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
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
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
