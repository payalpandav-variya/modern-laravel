<?php

use App\Enums\ApiRoutes;
use App\Enums\TransactionStatus;
use App\Models\Customer;
use App\Models\Gateway;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants/{merchant}/transactions as a MerchantAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForMerchantAdmin();

        // Create customer
        $this->customer = $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                Customer::factory()->individual()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        // Create gateway
        $this
            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
            ->postJson(
                route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                Gateway::factory()->active()->make(['merchant_id' => $this->merchant['id']])->toArray()
            )
            ->assertCreated();

        $this->transactions = [];
        $states = TransactionStatus::cases();

        for ($i = 0; $i < 101; $i++) {
            $transaction = Transaction::factory()->credit()->make();
            $paymentMethod = PaymentMethod::factory()->savings()->make();

            $transactionData = $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_TRANSACTION, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->customer['id'],
                    ]),
                    [
                        'amount' => $transaction->amount,
                        'transaction_type' => $transaction->transaction_type,
                        'payment_method' => [
                            'payment_type' => $paymentMethod->payment_type,
                            'account_type' => $paymentMethod->account_type,
                            'account_number' => $paymentMethod->account_number,
                            'routing_number' => $paymentMethod->routing_number,
                        ],
                    ]
                )
                ->assertCreated()
                ->json('data');

            // Update the timestamp and state in database
            $transactionModel = Transaction::find($transactionData['id']);

            $transactionModel->latestTransactionState()->update([
                'state' => $states[$i % count($states)]->value,
            ]);

            $transactionModel->forceFill([
                'created_at' => now()->subDays($i),
                'updated_at' => now()->subDays($i),
            ])->save();

            $this->transactions[] = $transactionModel->fresh()->toArray();
        }

        $this->transactions = collect($this->transactions)->values()
            ->map(fn ($t) => collect($t)->except([
                'payment_method',
                'merchant_id',
                'updated_at',
            ])->merge([
                'customer_id' => $this->customer['id'],
            ]))
            ->sortByDesc('created_at')
            ->toArray();

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made list the transactions for any Merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP OK and list the first page of 50 transaction sorted by created_at in descending order', function () {
            $page = collect($this->transactions)->take(50)->values()->toArray();

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, ['merchant' => $this->merchant['id']]))
                ->assertOk()
                ->assertJson(['data' => $page]);
        });

        describe('And a valid custom page size within limits is provided', function () {
            it('should respond with HTTP OK and list transactions based on the custom page size', function () {
                $page = collect($this->transactions)->take(5)->values()->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'size' => 5,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And the maximum page size is provided', function () {
            it('should respond with HTTP OK and list a maximum of 100 transactions', function () {
                $size = 100;
                $page = collect($this->transactions)->take($size)->values()->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'size' => $size,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And the page size exceeds the allowed maximum', function () {
            it('should respond with Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'size' => 101,
                    ]))
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The size field must not be greater than 100.',
                    ]);
            });
        });

        describe('And a second page is requested', function () {
            it('should respond with HTTP OK and list the appropriate transactions for the second page', function () {
                $page = collect($this->transactions)->skip(50)->take(50)->values()->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'page' => 2,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And the last page contains partial results', function () {
            it('should respond with HTTP OK and only return the remaining transactions', function () {
                $page = collect($this->transactions)->skip(50)->take(50)->values()->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'page' => 2,
                        'size' => 50,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And a non-existent page is requested', function () {
            it('should respond with HTTP OK and return an empty data set', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'page' => 999,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => []]);
            });
        });

        describe('And page is 0 specified', function () {
            it('should respond with Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'page' => 0,
                    ]))
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The page field must be at least 1.',
                    ]);
            });
        });

        describe('And page size is negative specified', function () {
            it('should respond with Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'size' => -5,
                    ]))
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The size field must be at least 1.',
                    ]);
            });
        });
    });

    describe('When a request is made list the transactions with created_from and created_to', function () {
        describe('When both created_from and created_to are specified', function () {
            it('should respond with HTTP OK and only transactions within the specified date range', function () {
                $createdFrom = now()->subDays(10)->toISOString();
                $createdTo = now()->toISOString();

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['created_at'] >= $createdFrom && $t['created_at'] <= $createdTo)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => $createdFrom,
                        'created_to' => $createdTo,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('When only created_from is provided', function () {
            it('should respond with HTTP OK and transactions from the given date until today', function () {
                $createdFrom = now()->subDays(5)->toISOString();

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['created_at'] >= $createdFrom)
                    ->take(50)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => $createdFrom,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('When only created_to is provided', function () {
            it('should respond with HTTP OK and transactions created up to the specified end date', function () {
                $createdTo = now()->subDays(3)->toISOString();

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['created_at'] <= $createdTo)
                    ->take(50)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_to' => $createdTo,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('When created_from is empty', function () {
            it('should respond with HTTP OK and return all transactions', function () {
                $expected = collect($this->transactions)->take(50)->values()->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => '',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('When created_to is empty', function () {
            it('should respond with HTTP OK and return all transactions', function () {
                $expected = collect($this->transactions)->take(50)->values()->toArray();
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_to' => '',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('created_from is after created_to', function () {
            it('should respond with HTTP OK and an empty data set', function () {
                $from = now()->toISOString();
                $to = now()->subDays(5)->toISOString();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => $from,
                        'created_to' => $to,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => []]);
            });
        });

        describe('When the date uses slashes instead of hyphens', function () {
            it('should respond with HTTP OK and only transactions within the specified date range', function () {
                $createdFrom = '2025/11/01';
                $createdTo = '2025/11/18';

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['created_at'] >= $createdFrom && $t['created_at'] <= $createdTo)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => $createdFrom,
                        'created_to' => $createdTo,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('When the date string is completely malformed', function () {
            it('should respond with Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => fake()->word,
                        'created_to' => fake()->word,
                    ]))
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The created from field must be a valid date. (and 1 more error)',
                    ]);
            });
        });

        describe('When the month or day values are outside valid ranges', function () {
            it('should respond with Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => '2025-13-45',
                        'created_to' => '2025-11-18',
                    ]))
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The created from field must be a valid date.',
                    ]);
            });
        });

        describe('When the date is not a valid calendar day', function () {
            it('should respond with Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => '2025-02-30',
                        'created_to' => '2025-11-18',
                    ]))
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The created from field must be a valid date.',
                    ]);
            });
        });

    });

    describe('When a request is made to list transactions with state filters', function () {
        collect(TransactionStatus::cases())->each(function ($status) {
            describe("When filtering transactions by state '{$status->value}'", function () use ($status) {
                it("should respond with HTTP OK and only transactions with state '{$status->value}'", function () use ($status) {
                    $expected = collect($this->transactions)
                        ->filter(fn ($t) => $t['transaction_state']['state'] === $status->value)
                        ->take(50)
                        ->values()
                        ->toArray();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                        ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                            'merchant' => $this->merchant['id'],
                            'state' => $status->value,
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $expected]);
                });
            });
        });

        describe('When multiple states with comma-separated provided', function () {
            it('should respond with HTTP OK and transactions matching any of the provided states', function () {
                $states = 'pending,error';
                $expected = collect($this->transactions)
                    ->filter(fn ($t) => in_array($t['transaction_state']['state'], explode(',', $states)))
                    ->take(50)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'state' => $states,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('When multiple states with comma-separated provided and whitespace provided', function () {
            it('should respond with HTTP OK and transactions matching any of the provided states', function () {
                $states = ' pending , error, declined ';
                $expected = collect($this->transactions)
                    ->filter(fn ($t) => in_array($t['transaction_state']['state'], array_map('trim', explode(',', $states))))
                    ->take(50)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'state' => $states,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('When duplicate states is provided', function () {
            it('should respond with HTTP OK and handle duplicate states and return matching transactions', function () {
                $states = 'declined,declined';
                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['transaction_state']['state'] === 'declined')
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'state' => $states,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('When empty state parameter provided', function () {
            it('should respond with HTTP OK and all transactions when state is empty', function () {
                $expected = collect($this->transactions)->take(50)->values()->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'state' => '',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('When Invalid state provided', function () {
            it('should respond with Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'state' => 'invalid_state',
                    ]))
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'Invalid state provided. Supported states: '.implode(', ', array_column(TransactionStatus::cases(), 'value')),
                    ]);
            });
        });

        describe('When state has uppercase values', function () {
            it('should respond with Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'state' => 'PENDING,Error',
                    ]))
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'Invalid state provided. Supported states: '.implode(', ', array_column(TransactionStatus::cases(), 'value')),
                    ]);
            });
        });

        describe('When unknown state values provided', function () {
            it('should respond with Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'state' => fake()->word, fake()->word,
                    ]))
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'Invalid state provided. Supported states: '.implode(', ', array_column(TransactionStatus::cases(), 'value')),
                    ]);
            });
        });

    });

    describe('When a request is made list the transactions with combination of filters', function () {
        describe('Pagination + Date Range Filtering', function () {
            it('should respond with HTTP OK and only transactions in range and correct page size', function () {
                $createdFrom = now()->subDays(7)->toISOString();
                $createdTo = now()->toISOString();

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['created_at'] >= $createdFrom &&
                        $t['created_at'] <= $createdTo
                    )
                    ->forPage(2, 10)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'page' => 2,
                        'size' => 10,
                        'created_from' => $createdFrom,
                        'created_to' => $createdTo,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('Pagination + State Filtering', function () {
            it('should respond with HTTP OK and only transactions matching state and paginated results', function () {
                $state = TransactionStatus::Pending->value;

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['transaction_state']['state'] === $state)
                    ->forPage(2, 5)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'page' => 2,
                        'size' => 5,
                        'state' => $state,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('Date Range + State Filtering', function () {
            it('should respond with HTTP OK and transactions within date range and matching state', function () {
                $createdFrom = now()->subDays(10)->toISOString();
                $createdTo = now()->toISOString();
                $state = TransactionStatus::Error->value;

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['created_at'] >= $createdFrom &&
                        $t['created_at'] <= $createdTo &&
                        $t['transaction_state']['state'] === $state
                    )
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => $createdFrom,
                        'created_to' => $createdTo,
                        'state' => $state,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('All Filters Combined', function () {
            it('should respond with HTTP OK and correct page matching date range and state filters', function () {
                $createdFrom = now()->subDays(7)->toISOString();
                $createdTo = now()->toISOString();

                $state = TransactionStatus::Declined->value;

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['created_at'] >= $createdFrom &&
                        $t['created_at'] <= $createdTo &&
                        $t['transaction_state']['state'] === $state
                    )
                    ->forPage(2, 10)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'page' => 2,
                        'size' => 10,
                        'created_from' => $createdFrom,
                        'created_to' => $createdTo,
                        'state' => $state,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('Filters With Empty Results', function () {
            it('should respond with HTTP OK and empty data when no transactions match filters', function () {
                $createdFrom = now()->addDays(7)->startOfDay()->toISOString();
                $createdTo = now()->addDays(7)->endOfDay()->toISOString();

                $state = TransactionStatus::Error->value;

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => $createdFrom,
                        'created_to' => $createdTo,
                        'state' => $state,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => []]);
            });
        });

        describe('Pagination + Multiple States', function () {
            it('should respond with HTTP OK and paginated results matching any of the given states', function () {
                $states = 'pending,error,declined';
                $stateArray = explode(',', $states);

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => in_array($t['transaction_state']['state'], $stateArray))
                    ->take(50)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'state' => $states,
                        'page' => 1,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('Date Range + Multiple States (No Pagination)', function () {
            it('should respond with HTTP OK and results matching date range and any of the provided states', function () {
                $createdFrom = now()->subDays(7)->startOfDay()->toISOString();
                $createdTo = now()->endOfDay()->toISOString();

                $states = 'pending,error';
                $expected = collect($this->transactions)
                    ->filter(fn ($t) => $t['created_at'] >= $createdFrom &&
                        $t['created_at'] <= $createdTo &&
                        in_array($t['transaction_state']['state'], explode(',', $states))
                    )
                    ->take(50)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'created_from' => $createdFrom,
                        'created_to' => $createdTo,
                        'state' => $states,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });

        describe('Extra irrelevant query parameters', function () {
            it('should respond with HTTP OK and ignore unknown query parameters and work as normal', function () {
                $states = 'pending,error';
                $stateArray = explode(',', $states);

                $expected = collect($this->transactions)
                    ->filter(fn ($t) => in_array($t['transaction_state']['state'], $stateArray))
                    ->take(50)
                    ->values()
                    ->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                    ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                        'merchant' => $this->merchant['id'],
                        'state' => $states,
                        'page' => 1,
                        'unknown_parameter' => fake()->word,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $expected]);
            });
        });
    });

    describe('When a request is made to list a transaction with a valid MerchantAdmin API Token for non-associated Merchant', function () {
        it('should respond with HTTP Not found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                    'merchant' => $this->unrelatedMerchant['id'],
                ]))
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                ]);
        });
    });

    describe('When a request is made to list the transactions for a non-existent merchant with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, ['merchant' => 999999]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to list a transaction for an invalid merchant id with a valid MerchantAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, [
                    'merchant' => $invalidMerchantId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to list transactions with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to list transactions with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->merchantAdmin['api_key']}")
                ->getJson(route(ApiRoutes::LIST_TRANSACTIONS, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
