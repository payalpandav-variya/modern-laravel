<?php

use App\Enums\ApiRoutes;
use App\Enums\GatewayStatus;
use App\Models\Gateway;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;

describe('POST /api/v1/merchants/{merchant}/gateways as a Global Super Admin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantsForGlobalSuperAdmin();

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to create an active ACH Gateway with a valid GlobalSuperAdmin API Token', function () {
        beforeEach(function () {
            $this->activeAchGateway = Gateway::factory()->active()->make()->toArray();
        });

        it('should respond with a HTTP OK and the newly created gateway', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->activeAchGateway)
                ->assertCreated()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', fn ($id) => Str::isUlid($id))
                    ->where('merchant_id', $this->merchant['id'])
                    ->where('payment_type', $this->activeAchGateway['payment_type'])
                    ->where('gateway_adapter', $this->activeAchGateway['gateway_adapter'])
                    ->where('status', $this->activeAchGateway['status'])
                    ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->missing('credentials')
                ));
        });

        describe('When additional fields are passed to the credentials field', function () {
            it('should respond with a HTTP OK and ignore extra fields in credentials', function () {
                $credentialsWithExtra = $this->activeAchGateway;
                $credentialsWithExtra['credentials']['secret_key'] = 'super-secret';

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $credentialsWithExtra)
                    ->assertCreated()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', fn ($id) => Str::isUlid($id))
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->activeAchGateway['payment_type'])
                        ->where('gateway_adapter', $this->activeAchGateway['gateway_adapter'])
                        ->where('status', $this->activeAchGateway['status'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->missing('credentials')
                    ));
            });
        });

        describe('But an active ACH Gateway already exists with for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->active()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->activeAchGateway)
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'An active or sandbox gateway for this payment type already exists for this merchant.',
                    ]);
            });
        });

        describe('But a sandbox ACH Gateway already exists with for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->sandbox()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->activeAchGateway)
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'An active or sandbox gateway for this payment type already exists for this merchant.',
                    ]);
            });
        });

        describe('And an inactive ACH Gateway already exists for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), [
                        ...$this->activeAchGateway,
                        'status' => GatewayStatus::Inactive,
                    ])
                    ->assertCreated();
            });

            it('should respond with a HTTP OK and the newly created gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->activeAchGateway)
                    ->assertCreated()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', fn ($id) => Str::isUlid($id))
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->activeAchGateway['payment_type'])
                        ->where('gateway_adapter', $this->activeAchGateway['gateway_adapter'])
                        ->where('status', $this->activeAchGateway['status'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->missing('credentials')
                    ));
            });
        });

    });

    describe('When a request is made to create a sandbox ACH Gateway with a valid GlobalSuperAdmin API Token', function () {
        beforeEach(function () {
            $this->sandboxAchGateway = Gateway::factory()->sandbox()->make()->toArray();
        });

        it('should respond with a HTTP OK and the newly created gateway', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->sandboxAchGateway)
                ->assertCreated()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', fn ($id) => Str::isUlid($id))
                    ->where('merchant_id', $this->merchant['id'])
                    ->where('payment_type', $this->sandboxAchGateway['payment_type'])
                    ->where('gateway_adapter', $this->sandboxAchGateway['gateway_adapter'])
                    ->where('status', $this->sandboxAchGateway['status'])
                    ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->missing('credentials')
                ));
        });

        describe('But an active ACH Gateway already exists with for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->active()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->sandboxAchGateway)
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'An active or sandbox gateway for this payment type already exists for this merchant.',
                    ]);
            });
        });

        describe('But a sandbox ACH Gateway already exists with for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->sandbox()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->sandboxAchGateway)
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'An active or sandbox gateway for this payment type already exists for this merchant.',
                    ]);
            });
        });

        describe('And an inactive ACH Gateway already exists for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->inactive()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond with a HTTP OK and the newly created gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->sandboxAchGateway)
                    ->assertCreated()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', fn ($id) => Str::isUlid($id))
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->sandboxAchGateway['payment_type'])
                        ->where('gateway_adapter', $this->sandboxAchGateway['gateway_adapter'])
                        ->where('status', $this->sandboxAchGateway['status'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->missing('credentials')
                    ));
            });
        });
    });

    describe('When a request is made to create an inactive ACH Gateway with a valid GlobalSuperAdmin API Token', function () {
        beforeEach(function () {
            $this->inactiveAchGateway = Gateway::factory()->inactive()->make()->toArray();
        });

        it('should respond with a HTTP OK and the newly created gateway', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->inactiveAchGateway)
                ->assertCreated()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', fn ($id) => Str::isUlid($id))
                    ->where('merchant_id', $this->merchant['id'])
                    ->where('payment_type', $this->inactiveAchGateway['payment_type'])
                    ->where('gateway_adapter', $this->inactiveAchGateway['gateway_adapter'])
                    ->where('status', $this->inactiveAchGateway['status'])
                    ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->missing('credentials')
                ));
        });

        describe('But an active ACH Gateway already exists with for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->active()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond with a HTTP OK and the newly created gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->inactiveAchGateway)
                    ->assertCreated()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', fn ($id) => Str::isUlid($id))
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->inactiveAchGateway['payment_type'])
                        ->where('gateway_adapter', $this->inactiveAchGateway['gateway_adapter'])
                        ->where('status', $this->inactiveAchGateway['status'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->missing('credentials')
                    ));
            });
        });

        describe('And a sandbox ACH Gateway already exists with for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->sandbox()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond with a HTTP OK and the newly created gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->inactiveAchGateway)
                    ->assertCreated()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', fn ($id) => Str::isUlid($id))
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->inactiveAchGateway['payment_type'])
                        ->where('gateway_adapter', $this->inactiveAchGateway['gateway_adapter'])
                        ->where('status', $this->inactiveAchGateway['status'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->missing('credentials')
                    ));
            });
        });

        describe('And an inactive ACH Gateway already exists for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->inactive()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond with a HTTP OK and the newly created gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]), $this->inactiveAchGateway)
                    ->assertCreated()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', fn ($id) => Str::isUlid($id))
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->inactiveAchGateway['payment_type'])
                        ->where('gateway_adapter', $this->inactiveAchGateway['gateway_adapter'])
                        ->where('status', $this->inactiveAchGateway['status'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->missing('credentials')
                    ));
            });
        });
    });

    describe('When a request is made to create a gateway', function () {
        describe('With an invalid payment_type property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'payment_type' => fake()->word,
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The selected payment type is invalid.',
                        'errors' => [
                            'payment_type' => ['The selected payment type is invalid.'],
                        ],
                    ]);
            });
        });

        describe('Without a payment_type property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'payment_type' => null,
                        ]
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

        describe('Without a gateway_adapter property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'gateway_adapter' => null,
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The gateway adapter field is required.',
                        'errors' => [
                            'gateway_adapter' => ['The gateway adapter field is required.'],
                        ],
                    ]);
            });
        });

        describe('with a blank gateway_adapter property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'gateway_adapter' => '',
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The gateway adapter field is required.',
                        'errors' => [
                            'gateway_adapter' => ['The gateway adapter field is required.'],
                        ],
                    ]);
            });
        });

        describe('with a gateway_adapter property containing invalid special characters', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'gateway_adapter' => fake()->word().' @!$%^&*()',
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'Gateway adapter can include letters, numbers, spaces, hyphens, underscores and hashes only.',
                        'errors' => [
                            'gateway_adapter' => ['Gateway adapter can include letters, numbers, spaces, hyphens, underscores and hashes only.'],
                        ],
                    ]);
            });
        });

        describe('Without a credentials property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'credentials' => null,
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The credentials field is required. (and 1 more error)',
                        'errors' => [
                            'credentials' => ['The credentials field is required.'],
                            'credentials.api_key' => ['The credentials.api key field is required.'],
                        ],
                    ]);
            });
        });

        describe('With an empty credentials property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'credentials' => [],
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The credentials field is required. (and 1 more error)',
                        'errors' => [
                            'credentials' => ['The credentials field is required.'],
                            'credentials.api_key' => ['The credentials.api key field is required.'],
                        ],
                    ]);
            });
        });

        describe('With a empty credentials.api_key property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'credentials' => ['api_key' => ''],
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The credentials.api key field is required.',
                        'errors' => [
                            'credentials.api_key' => ['The credentials.api key field is required.'],
                        ],
                    ]);
            });
        });

        describe('Without a status property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'status' => null,
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The status field is required.',
                        'errors' => [
                            'status' => ['The status field is required.'],
                        ],
                    ]);
            });
        });

        describe('With invalid a status property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        [
                            ...Gateway::factory()
                                ->make()
                                ->toArray(),
                            'status' => fake()->word,
                        ]
                    )
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The selected status is invalid.',
                        'errors' => [
                            'status' => ['The selected status is invalid.'],
                        ],
                    ]);
            });
        });
    });

    describe('When a request is made to create a Gateway for a non-existing merchant with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, ['merchant' => 999999]),
                    Gateway::factory()->make()->toArray()
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to create a Gateway for an invalid merchant id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_GATEWAY, [
                    'merchant' => $invalidMerchantId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to create a Gateway with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);
            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, $this->merchant['id']),
                    Gateway::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to create a Gateway without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, $this->merchant['id']),
                    Gateway::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to create a Gateway with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->postJson(
                    route(ApiRoutes::CREATE_GATEWAY, $this->merchant['id']),
                    Gateway::factory()->make()->toArray()
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
