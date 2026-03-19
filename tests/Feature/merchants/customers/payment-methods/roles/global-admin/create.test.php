<?php

use App\Enums\AccountType;
use App\Enums\ApiRoutes;
use App\Models\Customer;
use App\Models\PaymentMethod;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;

describe('POST /api/v1/merchants/{merchant}/customers/{customer}/payment_methods as a Global Super Admin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantsForGlobalSuperAdmin();

        // Customer for the first merchant
        $this->customer = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                Customer::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        // Customer for the second merchant (needed for tests where customer doesn't belong to merchant)
        $this->anotherCustomer = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->anotherMerchant['id']]),
                Customer::factory()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        $this->app['auth']->forgetGuards();
    });

    collect([
        ['account_type' => AccountType::Checking->value],
        ['account_type' => AccountType::Savings->value],
    ])->each(function ($scenario) {
        describe("When creating an ACH {$scenario['account_type']} payment method with a valid GlobalSuperAdmin API Token", function () use ($scenario) {
            it('should respond with a HTTP Created and the newly created payment method', function () use ($scenario) {
                $paymentMethodPayload = PaymentMethod::factory()->{$scenario['account_type']}()->make()->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->customer['id']]), $paymentMethodPayload)
                    ->assertCreated()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', fn ($id) => Str::isUlid($id))
                        ->where('payment_type', $paymentMethodPayload['payment_type'])
                        ->where('account_type', $paymentMethodPayload['account_type'])
                        ->where('account_last4', '*'.substr($paymentMethodPayload['account_number'], -4))
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->missingAll(['account_number', 'routing_number'])
                    ));
            });
        });
    });

    describe('When a request is made to create a payment method', function () {
        beforeEach(function () {
            $this->paymentMethod = PaymentMethod::factory()->make()->toArray();
        });

        describe('With an invalid payment_type property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        [
                            ...$this->paymentMethod,
                            'payment_type' => fake()->word(),
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => "The selected payment type is invalid. Only 'ACH' is supported.",
                        'errors' => [
                            'payment_type' => ["The selected payment type is invalid. Only 'ACH' is supported."],
                        ],
                    ]);
            });
        });

        describe('Without a payment_type property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $missingPaymentTypePayload = $this->paymentMethod;
                unset($missingPaymentTypePayload['payment_type']);

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        $missingPaymentTypePayload
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The payment type field is required.',
                        'errors' => [
                            'payment_type' => ['The payment type field is required.'],
                        ],
                    ]);
            });
        });

        describe('With an invalid account_type property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        [
                            ...$this->paymentMethod,
                            'account_type' => fake()->word(),
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => "The selected account type is invalid. Only 'checking' or 'savings' are supported.",
                        'errors' => [
                            'account_type' => ["The selected account type is invalid. Only 'checking' or 'savings' are supported."],
                        ],
                    ]);
            });
        });

        describe('Without an account_type property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $missingAccountTypePayload = $this->paymentMethod;
                unset($missingAccountTypePayload['account_type']);

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        $missingAccountTypePayload
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The account type field is required.',
                        'errors' => [
                            'account_type' => ['The account type field is required.'],
                        ],
                    ]);
            });
        });

        describe('With an invalid account_number property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        [
                            ...$this->paymentMethod,
                            'account_number' => fake()->word(),
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The account number field must be between 6 and 17 digits.',
                        'errors' => [
                            'account_number' => ['The account number field must be between 6 and 17 digits.'],
                        ],
                    ]);
            });
        });

        describe('With an account_number that is too short', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        [
                            ...$this->paymentMethod,
                            'account_number' => fake()->numerify('#####'), // 5 digits, too short
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The account number field must be between 6 and 17 digits.',
                        'errors' => [
                            'account_number' => ['The account number field must be between 6 and 17 digits.'],
                        ],
                    ]);
            });
        });

        describe('With an account_number that is too long', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        [
                            ...$this->paymentMethod,
                            'account_number' => fake()->numerify(str_repeat('#', 18)), // 18 digits, too long
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The account number field must be between 6 and 17 digits.',
                        'errors' => [
                            'account_number' => ['The account number field must be between 6 and 17 digits.'],
                        ],
                    ]);
            });
        });

        describe('Without an account_number property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $missingAccountNumberPayload = $this->paymentMethod;
                unset($missingAccountNumberPayload['account_number']);

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        $missingAccountNumberPayload
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The account number field is required.',
                        'errors' => [
                            'account_number' => ['The account number field is required.'],
                        ],
                    ]);
            });
        });

        describe('With an invalid routing_number property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        [
                            ...$this->paymentMethod,
                            'routing_number' => fake()->word(),
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The routing number field must be 9 digits.',
                        'errors' => [
                            'routing_number' => ['The routing number field must be 9 digits.'],
                        ],
                    ]);
            });
        });

        describe('Without a routing_number property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $missingRoutingNumberPayload = $this->paymentMethod;
                unset($missingRoutingNumberPayload['routing_number']);

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        $missingRoutingNumberPayload
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The routing number field is required.',
                        'errors' => [
                            'routing_number' => ['The routing number field is required.'],
                        ],
                    ]);
            });
        });

        describe('With a routing_number that is too short', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        [
                            ...$this->paymentMethod,
                            'routing_number' => fake()->numerify('########'), // 8 digits, should be 9
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The routing number field must be 9 digits.',
                        'errors' => [
                            'routing_number' => ['The routing number field must be 9 digits.'],
                        ],
                    ]);
            });
        });

        describe('With a routing_number that is too long', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                            'merchant' => $this->merchant['id'],
                            'customer' => $this->customer['id'],
                        ]),
                        [
                            ...$this->paymentMethod,
                            'routing_number' => fake()->numerify('############'), // 12 digits, too long
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The routing number field must be 9 digits.',
                        'errors' => [
                            'routing_number' => ['The routing number field must be 9 digits.'],
                        ],
                    ]);
            });
        });

        describe('With routing number checksum validation', function () {
            describe('With invalid routing number checksums', function () {
                it('should respond with HTTP Unprocessable Entity', function () {
                    $invalidRoutingNumberPaymentMethod = PaymentMethod::factory()->withInvalidRouting()->make()->toArray();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                                'merchant' => $this->merchant['id'],
                                'customer' => $this->customer['id'],
                            ]),
                            $invalidRoutingNumberPaymentMethod
                        )
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'The routing number failed checksum validation.',
                            'errors' => [
                                'routing_number' => ['The routing number failed checksum validation.'],
                            ],
                        ]);
                });
            });

            describe('With valid routing number checksums', function () {
                it('should respond with a HTTP Created and the newly created payment method', function () {
                    $validRoutingNumberPaymentMethod = PaymentMethod::factory()->withValidRouting()->make()->toArray();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                                'merchant' => $this->merchant['id'],
                                'customer' => $this->customer['id'],
                            ]),
                            $validRoutingNumberPaymentMethod
                        )
                        ->assertCreated();
                });
            });
        });
    });

    describe('When a request is made to create a payment method for a non-existing merchant with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                        'merchant' => 999999,
                        'customer' => $this->customer['id'],
                    ]),
                    PaymentMethod::factory()->make()->toArray()
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to create a payment method for a non-existing customer with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                        'merchant' => $this->merchant['id'],
                        'customer' => 999999,
                    ]),
                    PaymentMethod::factory()->make()->toArray()
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Customer] 999999',
                ]);
        });
    });

    describe('When a request is made with a customer that does not belong to the merchant', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                        'merchant' => $this->anotherMerchant['id'], // different merchant
                        'customer' => $this->customer['id'],       // original customer
                    ]),
                    PaymentMethod::factory()->make()->toArray()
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
                ->postJson(
                    route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                        'merchant' => $this->merchant['id'],         // original merchant
                        'customer' => $this->anotherCustomer['id'], // customer of another merchant
                    ]),
                    PaymentMethod::factory()->make()->toArray()
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Customer] '.$this->anotherCustomer['id'],
                ]);
        });
    });

    describe('When a request is made to create a payment method with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);
            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->postJson(
                    route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->customer['id'],
                    ]),
                    PaymentMethod::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to create a payment method for an invalid merchant id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                    'merchant' => $invalidMerchantId,
                    'customer' => $this->customer['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to create a payment method for an invalid customer id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidCustomerId = ' '.$this->customer['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                    'merchant' => $this->merchant['id'],
                    'customer' => $invalidCustomerId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to create a payment method without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->postJson(
                    route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->customer['id'],
                    ]),
                    PaymentMethod::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to create a payment method with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_PAYMENT_METHOD, [
                        'merchant' => $this->merchant['id'],
                        'customer' => $this->customer['id'],
                    ]),
                    PaymentMethod::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
