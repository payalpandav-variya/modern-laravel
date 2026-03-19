<?php

use App\Enums\ApiRoutes;
use App\Enums\CustomerType;
use App\Models\Customer;
use App\Models\Gateway;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Symfony\Component\HttpFoundation\Response as HttpStatus;
use Tests\Feature\merchants\customers\transactions\TransactionScenarios;

describe('POST /api/v1/merchants/{merchant}/customers/{customer}/transactions', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        setupMerchantsForMerchantAdmin();

        $this->customers = [
            CustomerType::Individual->value => $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                    Customer::factory()
                        ->individual()
                        ->make()
                        ->toArray()
                )
                ->assertCreated()
                ->json('data'),

            CustomerType::Business->value => $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                    Customer::factory()
                        ->business()
                        ->make()
                        ->toArray()
                )
                ->assertCreated()
                ->json('data'),
        ];

        $this->otherCustomers = [
            CustomerType::Individual->value => $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->unrelatedMerchant['id']]),
                    Customer::factory()
                        ->individual()
                        ->make()
                        ->toArray()
                )
                ->assertCreated()
                ->json('data'),

            CustomerType::Business->value => $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
                ->postJson(
                    route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->unrelatedMerchant['id']]),
                    Customer::factory()
                        ->business()
                        ->make()
                        ->toArray()
                )
                ->assertCreated()
                ->json('data'),
        ];

        $this->app['auth']->forgetGuards();
    });

    TransactionScenarios::roles()->each(function ($role) {
        describe("as a {$role['description']}", function () use ($role) {
            beforeEach(function () use ($role) {
                $this->apiUser = $role['role'] === 'merchantAdmin' ? $this->merchantAdmin : $this->globalSuperAdmin->toArray();
            });

            TransactionScenarios::activeGateways()->each(function ($gateway) {
                describe("Given the merchant has a Payliance Gateway that is in the {$gateway['gateway_status']} state", function () use ($gateway) {
                    beforeEach(function () use ($gateway) {
                        $gateway_status = $gateway['gateway_status'];
                        $gateway_api_key = $gateway['gateway_api_key'];

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                                Gateway::factory()
                                    ->inactive()
                                    ->make([
                                        'merchant_id' => $this->merchant['id'],
                                    ])
                                    ->toArray()
                            )
                            ->assertCreated();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                                Gateway::factory()
                                    ->{$gateway_status}()
                                    ->state([
                                        'merchant_id' => $this->merchant['id'],
                                        'credentials' => ['api_key' => $gateway_api_key],
                                    ])
                                    ->make()
                                    ->toArray()
                            )
                            ->assertCreated();

                        $this->app['auth']->forgetGuards();
                    });

                    TransactionScenarios::transactions()->each(function ($scenario) use ($gateway) {
                        describe("When a {$scenario['transaction_type']} transaction is made between the Merchant and a(n) {$scenario['customer_type']} customer with a valid Merchant Admin API Key", function () use ($scenario, $gateway) {
                            beforeEach(function () use ($scenario, $gateway) {
                                $this->customer = $this->customers[$scenario['customer_type']];

                                Http::fake([
                                    $gateway['gateway_api_host'].$scenario['gateway_api_endpoint'] => Http::response([
                                        'AuthorizationId' => fake()->numerify('##########'),
                                        'ValidationCode' => 1,
                                        'successful' => true,
                                        'message' => 'Transaction approved',
                                    ], HttpStatus::HTTP_OK),
                                ]);

                                $this->app['auth']->forgetGuards();
                            });

                            describe("And the payment method is a {$scenario['account_type']} account", function () use ($scenario, $gateway) {
                                beforeEach(function () use ($scenario) {
                                    $account_type = $scenario['account_type'];
                                    $transaction_type = $scenario['transaction_type'];
                                    $this->transaction = Transaction::factory()->{$transaction_type}()->make();

                                    $this->payment_method = PaymentMethod::factory()->{$account_type}()->make();

                                    $paymentMethod = $this
                                        ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                                        ->postJson(route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                                            'merchant' => $this->merchant['id'],
                                            'customer' => $this->customer['id']]), $this->payment_method->toArray())
                                        ->assertCreated();

                                    $this->transactionRequest = [
                                        'amount' => $this->transaction->amount,
                                        'transaction_type' => $this->transaction->transaction_type,
                                        'payment_method' => [
                                            'id' => $paymentMethod->json('data.id'),
                                        ],
                                    ];
                                });

                                it('should respond with a HTTP ACCEPTED and the newly created transaction in a pending state', function () {
                                    $this
                                        ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                                        ->postJson(
                                            route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                            $this->transactionRequest
                                        )
                                        ->assertAccepted()
                                        ->assertJson(fn (AssertableJson $json) => $json->has(
                                            'data',
                                            fn (AssertableJson $data) => $data
                                                ->where('id', fn ($id) => Str::isUlid($id))
                                                ->where('currency', 'usd')
                                                ->where('amount', $this->transactionRequest['amount'])
                                                ->has(
                                                    'transaction_state',
                                                    fn (AssertableJson $ts) => $ts
                                                        ->where('state', 'pending')
                                                        ->where('message', 'Pending processing')
                                                        ->where('date', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                )
                                                ->where('transaction_type', $this->transactionRequest['transaction_type'])
                                                ->has(
                                                    'payment_method',
                                                    fn (AssertableJson $pm) => $pm
                                                        ->where('id', fn ($id) => Str::isUlid($id))
                                                        ->where('payment_type', $this->payment_method->payment_type)
                                                        ->where('account_type', $this->payment_method->account_type)
                                                        ->where('account_last4', $this->payment_method->account_last4)
                                                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                )
                                                ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                        ));
                                });

                                it("should have created a corresponding {$scenario['transaction_type']} transaction in Payliance", function () use ($scenario, $gateway) {
                                    $data = $this
                                        ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                                        ->postJson(
                                            route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                            $this->transactionRequest
                                        )
                                        ->assertAccepted()
                                        ->json('data');

                                    Http::assertSent(function ($request) use ($data, $scenario, $gateway) {
                                        return $request->url() == $gateway['gateway_api_host'].$scenario['gateway_api_endpoint'] &&
                                            $request->hasHeader('Authorization', 'Bearer '.$gateway['gateway_api_key']) &&
                                            $request['UniqueTranId'] == $data['id'] &&
                                            $request['Routing'] == $this->payment_method['routing_number'] &&
                                            $request['AccountNumber'] == $this->payment_method['account_number'] &&
                                            $request['CheckAmount'] == $this->transaction->check_amount &&
                                            $request['SecCode'] == $scenario['http_sec_code'] &&
                                            $request['AccountType'] == $scenario['http_account_type'] &&
                                            $request['FirstName'] == $this->customer['first_name'] &&
                                            $request['LastName'] == $this->customer['last_name'] &&
                                            $request['CompanyName'] == $this->customer['business_name'];
                                    });
                                });

                                TransactionScenarios::rtpErrors()->each(function ($rtpFailure) use ($gateway, $scenario) {
                                    describe("But there is a known rtp error with the code {$rtpFailure['validation_code']}", function () use ($gateway, $scenario, $rtpFailure) {
                                        beforeEach(function () use ($scenario, $gateway, $rtpFailure) {
                                            app()->forgetInstance(get_class(Http::getFacadeRoot()));
                                            Http::clearResolvedInstances();

                                            Http::fake([
                                                $gateway['gateway_api_host'].$scenario['gateway_api_endpoint'] => Http::response([
                                                    'ValidationCode' => $rtpFailure['validation_code'],
                                                    'successful' => false,
                                                    'message' => $rtpFailure['message'],
                                                ], HttpStatus::HTTP_OK),
                                            ]);
                                        });

                                        it('should respond with a HTTP CREATED, and the newly created entity in a declined state', function () use ($rtpFailure) {
                                            $error_message = Storage::json('payliance-declines.json')[$rtpFailure['validation_code']];

                                            $this
                                                ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                                                ->postJson(
                                                    route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                                    $this->transactionRequest
                                                )
                                                ->assertCreated()
                                                ->assertJson(fn (AssertableJson $json) => $json->has(
                                                    'data',
                                                    fn (AssertableJson $data) => $data
                                                        ->where('id', fn ($id) => Str::isUlid($id))
                                                        ->where('currency', 'usd')
                                                        ->where('amount', $this->transactionRequest['amount'])
                                                        ->has(
                                                            'transaction_state',
                                                            fn (AssertableJson $ts) => $ts
                                                                ->where('state', 'error')
                                                                ->where('message', $error_message['reason'])
                                                                ->where('date', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        )
                                                        ->where('transaction_type', $this->transactionRequest['transaction_type'])
                                                        ->has(
                                                            'payment_method',
                                                            fn (AssertableJson $pm) => $pm
                                                                ->where('id', fn ($id) => Str::isUlid($id))
                                                                ->where('payment_type', $this->payment_method->payment_type)
                                                                ->where('account_type', $this->payment_method->account_type)
                                                                ->where('account_last4', $this->payment_method->account_last4)
                                                                ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                                ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        )
                                                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                ));
                                        });
                                    });
                                });

                                TransactionScenarios::rtpDeclines()->each(function ($rtpFailure) use ($gateway, $scenario) {
                                    describe("But there is a known rtp failure with the code {$rtpFailure['validation_code']}", function () use ($gateway, $scenario, $rtpFailure) {
                                        beforeEach(function () use ($scenario, $gateway, $rtpFailure) {
                                            app()->forgetInstance(get_class(Http::getFacadeRoot()));
                                            Http::clearResolvedInstances();

                                            Http::fake([
                                                $gateway['gateway_api_host'].$scenario['gateway_api_endpoint'] => Http::response([
                                                    'ValidationCode' => $rtpFailure['validation_code'],
                                                    'successful' => false,
                                                    'message' => $rtpFailure['message'],
                                                ], HttpStatus::HTTP_OK),
                                            ]);
                                        });

                                        it('should respond with a HTTP CREATED, and the newly created entity in a declined state', function () use ($rtpFailure) {
                                            $decline_message = Storage::json('payliance-declines.json')[$rtpFailure['validation_code']];

                                            $json = $this
                                                ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                                                ->postJson(
                                                    route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                                    $this->transactionRequest
                                                )
                                                ->assertCreated()
                                                ->assertJson(fn (AssertableJson $json) => $json->has(
                                                    'data',
                                                    fn (AssertableJson $data) => $data
                                                        ->where('id', fn ($id) => Str::isUlid($id))
                                                        ->where('currency', 'usd')
                                                        ->where('amount', $this->transactionRequest['amount'])
                                                        ->has(
                                                            'transaction_state',
                                                            fn (AssertableJson $ts) => $ts
                                                                ->where('state', 'declined')
                                                                ->where('message', $decline_message['reason'])
                                                                ->where('date', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        )
                                                        ->where('transaction_type', $this->transactionRequest['transaction_type'])
                                                        ->has(
                                                            'payment_method',
                                                            fn (AssertableJson $pm) => $pm
                                                                ->where('id', fn ($id) => Str::isUlid($id))
                                                                ->where('payment_type', $this->payment_method->payment_type)
                                                                ->where('account_type', $this->payment_method->account_type)
                                                                ->where('account_last4', $this->payment_method->account_last4)
                                                                ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                                ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        )
                                                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                ));
                                        });
                                    });
                                });

                                TransactionScenarios::rtpUnknowns()->each(function ($rtpFailure) use ($gateway, $scenario) {
                                    describe("But there is a known rtp decline with the code {$rtpFailure['validation_code']}", function () use ($gateway, $scenario, $rtpFailure) {
                                        beforeEach(function () use ($scenario, $gateway, $rtpFailure) {
                                            app()->forgetInstance(get_class(Http::getFacadeRoot()));
                                            Http::clearResolvedInstances();

                                            Http::fake([
                                                $gateway['gateway_api_host'].$scenario['gateway_api_endpoint'] => Http::response([
                                                    'ValidationCode' => $rtpFailure['validation_code'],
                                                    'successful' => false,
                                                    'message' => $rtpFailure['message'],
                                                ], HttpStatus::HTTP_OK),
                                            ]);
                                        });

                                        it('should respond with a HTTP CREATED, and the newly created entity in a declined state', function () {
                                            $json = $this
                                                ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                                                ->postJson(
                                                    route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                                    $this->transactionRequest
                                                )
                                                ->assertCreated()
                                                ->assertJson(fn (AssertableJson $json) => $json->has(
                                                    'data',
                                                    fn (AssertableJson $data) => $data
                                                        ->where('id', fn ($id) => Str::isUlid($id))
                                                        ->where('currency', 'usd')
                                                        ->where('amount', $this->transactionRequest['amount'])
                                                        ->has(
                                                            'transaction_state',
                                                            fn (AssertableJson $ts) => $ts
                                                                ->where('state', 'error')
                                                                ->where('message', 'Unknown error')
                                                                ->where('date', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        )
                                                        ->where('transaction_type', $this->transactionRequest['transaction_type'])
                                                        ->has(
                                                            'payment_method',
                                                            fn (AssertableJson $pm) => $pm
                                                                ->where('id', fn ($id) => Str::isUlid($id))
                                                                ->where('payment_type', $this->payment_method->payment_type)
                                                                ->where('account_type', $this->payment_method->account_type)
                                                                ->where('account_last4', $this->payment_method->account_last4)
                                                                ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                                ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        )
                                                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                ));
                                        });
                                    });
                                });

                                TransactionScenarios::httpErrors()->each(function ($httpError) use ($scenario, $gateway) {
                                    describe("But there is an unexpected HTTP Response with the status code {$httpError['status_code']} from the Payliance API", function () use ($gateway, $scenario, $httpError) {
                                        beforeEach(function () use ($scenario, $gateway, $httpError) {
                                            app()->forgetInstance(get_class(Http::getFacadeRoot()));
                                            Http::clearResolvedInstances();

                                            Http::fake([
                                                $gateway['gateway_api_host'].$scenario['gateway_api_endpoint'] => Http::response($httpError['message'], $httpError['status_code']),
                                            ]);
                                        });

                                        it('should respond with a HTTP CREATED, and the newly created entity in an error state', function () {
                                            $json = $this
                                                ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                                                ->postJson(
                                                    route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                                    $this->transactionRequest
                                                )
                                                ->assertCreated()
                                                ->assertJson(fn (AssertableJson $json) => $json->has(
                                                    'data',
                                                    fn (AssertableJson $data) => $data
                                                        ->where('id', fn ($id) => Str::isUlid($id))
                                                        ->where('currency', 'usd')
                                                        ->where('amount', $this->transactionRequest['amount'])
                                                        ->has(
                                                            'transaction_state',
                                                            fn (AssertableJson $ts) => $ts
                                                                ->where('state', 'error')
                                                                ->where('message', 'Unknown error')
                                                                ->where('date', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        )
                                                        ->where('transaction_type', $this->transactionRequest['transaction_type'])
                                                        ->has(
                                                            'payment_method',
                                                            fn (AssertableJson $pm) => $pm
                                                                ->where('id', fn ($id) => Str::isUlid($id))
                                                                ->where('payment_type', $this->payment_method->payment_type)
                                                                ->where('account_type', $this->payment_method->account_type)
                                                                ->where('account_last4', $this->payment_method->account_last4)
                                                                ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                                ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        )
                                                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                ));
                                        });
                                    });
                                });

                                describe('But there is an connection error with the Payliance API', function () use ($gateway, $scenario) {
                                    beforeEach(function () use ($scenario, $gateway) {
                                        app()->forgetInstance(get_class(Http::getFacadeRoot()));
                                        Http::clearResolvedInstances();

                                        Http::fake([
                                            $gateway['gateway_api_host'].$scenario['gateway_api_endpoint'] => Http::failedConnection(),
                                        ]);
                                    });

                                    it('should respond with a HTTP CREATED, and the newly created entity in an error state', function () {
                                        $json = $this
                                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                                            ->postJson(
                                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                                $this->transactionRequest
                                            )
                                            ->assertCreated()
                                            ->assertJson(fn (AssertableJson $json) => $json->has(
                                                'data',
                                                fn (AssertableJson $data) => $data
                                                    ->where('id', fn ($id) => Str::isUlid($id))
                                                    ->where('currency', 'usd')
                                                    ->where('amount', $this->transactionRequest['amount'])
                                                    ->has(
                                                        'transaction_state',
                                                        fn (AssertableJson $ts) => $ts
                                                            ->where('state', 'error')
                                                            ->where('message', 'Unknown error')
                                                            ->where('date', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                    )
                                                    ->where('transaction_type', $this->transactionRequest['transaction_type'])
                                                    ->has(
                                                        'payment_method',
                                                        fn (AssertableJson $pm) => $pm
                                                            ->where('id', fn ($id) => Str::isUlid($id))
                                                            ->where('payment_type', $this->payment_method->payment_type)
                                                            ->where('account_type', $this->payment_method->account_type)
                                                            ->where('account_last4', $this->payment_method->account_last4)
                                                            ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                            ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                    )
                                                    ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                            ));
                                    });
                                });
                            });
                        });
                    });
                });
            });
            describe('When a transaction request has invalid or missing fields', function () {
                beforeEach(function () {
                    $this->customer = $this->customers[fake()->randomElement(CustomerType::cases())->value];
                    $this->transaction = Transaction::factory()->credit()->make();

                    $this->payment_method = PaymentMethod::factory()->checking()->make();

                    $response = $this
                        ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                        ->postJson(
                            route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                                'merchant' => $this->merchant['id'],
                                'customer' => $this->customer['id'],
                            ]),
                            $this->payment_method->toArray()
                        )
                        ->assertCreated();

                    $this->payment_method->id = $response->json('data.id');

                    $this->app['auth']->forgetGuards();
                });

                describe("Given the merchant hasn't set up a gateway", function () {
                    it('should respond with a HTTP Unprocessable when a transaction is attempted', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                [
                                    'amount' => $this->transaction->amount,
                                    'transaction_type' => $this->transaction->transaction_type,
                                    'payment_method' => [
                                        'id' => $this->payment_method->id,
                                    ],
                                ],
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => "This merchant doesn't support ACH",
                            ]);
                    });
                });

                describe('Given the merchant only has an inactive gateway', function () {
                    beforeEach(function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                                Gateway::factory()
                                    ->inactive()
                                    ->make([
                                        'merchant_id' => $this->merchant['id'],
                                    ])
                                    ->toArray()
                            )
                            ->assertCreated();

                        $this->app['auth']->forgetGuards();
                    });

                    it('should respond with a HTTP Unprocessable when a transaction is attempted', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                [
                                    'amount' => $this->transaction->amount,
                                    'transaction_type' => $this->transaction->transaction_type,
                                    'payment_method' => [
                                        'id' => $this->payment_method->id,
                                    ],
                                ],
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => "This merchant doesn't support ACH",
                            ]);
                    });
                });

                describe('When a request is made without an amount', function () {
                    it('should respond with a HTTP UNPROCESSABLE', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                [
                                    'transaction_type' => $this->transaction->transaction_type,
                                    'payment_method' => [
                                        'id' => $this->payment_method->id,
                                    ],
                                ],
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The amount field is required.',
                                'errors' => [
                                    'amount' => ['The amount field is required.'],
                                ],
                            ]);
                    });
                });

                describe('When a request is made with an amount that is not a number', function () {
                    it('should respond with a HTTP UNPROCESSABLE', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                [
                                    'amount' => fake()->sentence(),
                                    'transaction_type' => $this->transaction->transaction_type,
                                    'payment_method' => [
                                        'id' => $this->payment_method->id,
                                    ],
                                ],
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The amount field must be an integer.',
                                'errors' => [
                                    'amount' => ['The amount field must be an integer.'],
                                ],
                            ]);
                    });
                });

                describe('When a request is made with an amount that is valid decimal', function () {
                    it('should respond with a HTTP UNPROCESSABLE', function () {
                        $customer = $this->customers[fake()->randomElement(CustomerType::cases())->value];
                        $transaction = Transaction::factory()->credit()->make();
                        $payment_method = PaymentMethod::factory()->checking()->make();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $customer['id']]),
                                [
                                    'amount' => 400.81,
                                    'transaction_type' => $transaction->transaction_type,
                                    'payment_method' => [
                                        'payment_type' => $payment_method->payment_type,
                                        'account_type' => $payment_method->account_type,
                                        'account_number' => $payment_method->account_number,
                                        'routing_number' => $payment_method->routing_number,
                                    ],
                                ],
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The amount field must be an integer.',
                                'errors' => [
                                    'amount' => ['The amount field must be an integer.'],
                                ],
                            ]);
                    });
                });

                describe('When a request is made with an amount that is not decimal with two places', function () {
                    it('should respond with a HTTP UNPROCESSABLE', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                [
                                    'amount' => 400.181,
                                    'transaction_type' => $this->transaction->transaction_type,
                                    'payment_method' => [
                                        'id' => $this->payment_method->id,
                                    ],
                                ],
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The amount field must be an integer.',
                                'errors' => [
                                    'amount' => ['The amount field must be an integer.'],
                                ],
                            ]);
                    });
                });

                describe('When a request is made without a transaction type', function () {
                    it('should respond with a HTTP UNPROCESSABLE', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                [
                                    'amount' => $this->transaction->amount,
                                    'payment_method' => [
                                        'id' => $this->payment_method->id,
                                    ],
                                ],
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The transaction type field is required.',
                                'errors' => [
                                    'transaction_type' => ['The transaction type field is required.'],
                                ],
                            ]);
                    });
                });

                describe('When a request is made an invalid transaction type (not credit or debit)', function () {
                    it('should respond with a HTTP UNPROCESSABLE', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $this->customer['id']]),
                                [
                                    'amount' => $this->transaction->amount,
                                    'transaction_type' => fake()->word(),
                                    'payment_method' => [
                                        'id' => $this->payment_method->id,
                                    ],
                                ],
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The selected transaction type is invalid.',
                                'errors' => [
                                    'transaction_type' => ['The selected transaction type is invalid.'],
                                ],
                            ]);
                    });
                });
            });

            describe('When a request is made without a payment method ID or payment method details', function () {
                it('should respond with a HTTP UNPROCESSABLE', function () {
                    $customer = $this->customers[fake()->randomElement(CustomerType::cases())->value];
                    $transaction = Transaction::factory()->credit()->make();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                        ->postJson(
                            route(ApiRoutes::CREATE_TRANSACTION, [
                                'merchant' => $this->merchant['id'],
                                'customer' => $customer['id'],
                            ]),
                            [
                                'amount' => $transaction->amount,
                                'transaction_type' => $transaction->transaction_type,
                                'payment_method' => [],
                            ],
                        )
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'The payment method field is required. (and 4 more errors)',
                            'errors' => [
                                'payment_method' => [
                                    'The payment method field is required.',
                                ],
                                'payment_method.payment_type' => [
                                    'The payment method.payment type field is required when payment method.id is not present.',
                                ],
                                'payment_method.account_type' => [
                                    'The payment method.account type field is required when payment method.id is not present.',
                                ],
                                'payment_method.account_number' => [
                                    'The payment method.account number field is required when payment method.id is not present.',
                                ],
                                'payment_method.routing_number' => [
                                    'The payment method.routing number field is required when payment method.id is not present.',
                                ],
                            ],
                        ]);
                });
            });

            describe('When a request is made without a payment method', function () {
                it('should respond with a HTTP UNPROCESSABLE', function () {
                    $customer = $this->customers[fake()->randomElement(CustomerType::cases())->value];
                    $transaction = Transaction::factory()->credit()->make();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                        ->postJson(
                            route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $customer['id']]),
                            [
                                'amount' => $transaction->amount,
                                'transaction_type' => $transaction->transaction_type,
                            ],
                        )
                        ->assertUnprocessable()
                        ->assertJson(
                            fn (AssertableJson $json) => $json
                                ->where('message', fn ($msg) => Str::contains($msg, 'The payment method field is required.'))
                                ->where('errors.payment_method', ['The payment method field is required.'])
                                ->etc()
                        );
                });
            });

            describe('When a transaction request involves invalid or mismatched payment methods', function () {
                beforeEach(function () {
                    // pick a random customer
                    $this->customer = $this->customers[fake()->randomElement(CustomerType::cases())->value];
                    $this->otherCustomer = fake()->randomElement($this->otherCustomers);

                    // create an active gateway for the merchant
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin['api_key']}")
                        ->postJson(
                            route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                            Gateway::factory()
                                ->active()
                                ->state([
                                    'merchant_id' => $this->merchant['id'],
                                    'credentials' => ['api_key' => fake()->md5()],
                                ])
                                ->make()
                                ->toArray()
                        )
                        ->assertCreated();

                    $this->transaction = Transaction::factory()->credit()->make();
                });

                describe('When a request is made with a non-existing payment method ID', function () {
                    it('should respond with HTTP Not Found', function () {

                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, [
                                    'merchant' => $this->merchant['id'],
                                    'customer' => $this->customer['id'],
                                ]),
                                [
                                    'amount' => $this->transaction->amount,
                                    'transaction_type' => $this->transaction->transaction_type,
                                    'payment_method' => ['id' => Str::ulid()],
                                ]
                            )
                            ->assertNotFound()
                            ->assertJson([
                                'message' => 'Payment method not found or not linked to this customer.',
                            ]);
                    });
                });

                describe('When a request is made with a payment method that belongs to another customer', function () {
                    it('should respond with HTTP Not Found', function () {
                        $foreignPaymentMethod = PaymentMethod::factory()->checking()->create([
                            'customer_id' => $this->otherCustomer['id'],
                        ]);

                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, [
                                    'merchant' => $this->merchant['id'],
                                    'customer' => $this->customer['id'],
                                ]),
                                [
                                    'amount' => $this->transaction->amount,
                                    'transaction_type' => $this->transaction->transaction_type,
                                    'payment_method' => ['id' => $foreignPaymentMethod->id],
                                ]
                            )
                            ->assertNotFound()
                            ->assertJson([
                                'message' => 'Payment method not found or not linked to this customer.',
                            ]);
                    });
                });
            });

            describe('When a request is made to create a Transaction for a non existing customer with a valid Merchant Admin API Token', function () {
                it('should respond with HTTP Not Found', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                        ->postJson(
                            route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => 999999]),
                            []
                        )
                        ->assertNotFound()
                        ->assertJson([
                            'message' => 'No query results for model [Customer] 999999',
                        ]);
                });
            });

            describe('When a request is made to create a Transaction for a customer that belongs to another merchant with a valid Merchant Admin API Token', function () {
                it('should respond with HTTP Not Found', function () {
                    $customer = fake()->randomElement($this->otherCustomers);
                    $this
                        ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                        ->postJson(
                            route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $customer['id']]),
                            []
                        )
                        ->assertNotFound()
                        ->assertJson([
                            'message' => "No query results for model [Customer] {$customer['id']}",
                        ]);
                });
            });

            if ($role['role'] === 'merchantAdmin') {
                describe('When a request is made to create a Transaction for a merchant and customer not associated with the valid Merchant Admin API Token', function () {
                    it('should respond with HTTP Not Found', function () {
                        $customer = fake()->randomElement($this->otherCustomers);
                        $this
                            ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                            ->postJson(
                                route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->unrelatedMerchant['id'], 'customer' => $customer['id']]),
                                []
                            )
                            ->assertNotFound()
                            ->assertJson([
                                'message' => "No query results for model [Merchant] {$this->unrelatedMerchant['id']}",
                            ]);
                    });
                });
            }

            describe('When a request is made to create a Transaction for a non-existing merchant with a valid Merchant Admin API Token', function () {
                it('should respond with HTTP Not Found', function () {
                    $customer = fake()->randomElement($this->customers);
                    $this
                        ->withHeader('Authorization', "Bearer {$this->apiUser['api_key']}")
                        ->postJson(
                            route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => 999999, 'customer' => $customer['id']]),
                            []
                        )
                        ->assertNotFound()
                        ->assertJson([
                            'message' => 'No query results for model [Merchant] 999999',
                        ]);
                });
            });

            describe('When a request is made to create a Transaction with an invalid API Token', function () {
                it('should respond with HTTP Unauthorized', function () {
                    $customer = fake()->randomElement($this->customers);
                    $nonExistentToken = Str::random(40);
                    $this
                        ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                        ->postJson(
                            route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $customer['id']]),
                            []
                        )
                        ->assertUnauthorized()
                        ->assertJson([
                            'message' => 'Unauthenticated.',
                        ]);
                });
            });

            describe('When a request is made to create a transaction without an API Key', function () {
                it('should respond with HTTP Unauthorized', function () {
                    $customer = fake()->randomElement($this->customers);
                    $this
                        ->withoutHeader('Authorization')
                        ->postJson(
                            route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $customer['id']]),
                            []
                        )
                        ->assertUnauthorized()
                        ->assertJson([
                            'message' => 'Unauthenticated.',
                        ]);
                });
            });

            describe('When a request is made to create a Transaction with an invalid Authorization header', function () {
                it('should respond with HTTP Unauthorized', function () {
                    $customer = fake()->randomElement($this->customers);
                    $this
                        ->withHeader('Authorization', "Basic {$this->apiUser['api_key']}")
                        ->postJson(
                            route(ApiRoutes::CREATE_TRANSACTION, ['merchant' => $this->merchant['id'], 'customer' => $customer['id']]),
                            []
                        )
                        ->assertUnauthorized()
                        ->assertJson([
                            'message' => 'Unauthenticated.',
                        ]);
                });
            });
        });
    });
});
