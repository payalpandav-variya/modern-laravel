<?php

use App\Enums\ApiRoutes;
use App\Enums\GatewayStatus;
use App\Models\Gateway;
use App\Models\Merchant;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;

describe('PATCH /api/v1/merchants/{merchant}/gateways/{gateway} as a GlobalSuperAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantsForGlobalSuperAdmin();

        $this->gateway = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
            ->postJson(
                route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                Gateway::factory()->inactive()->make()->toArray()
            )
            ->assertCreated()
            ->json('data');

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to update active ACH gateway with a valid GlobalSuperAdmin API Token', function () {
        beforeEach(function () {
            $this->updateData = [
                'status' => GatewayStatus::Active->value,
                'gateway_adapter' => fake()->word,
                'credentials' => ['api_key' => fake()->password(32, 32)],
            ];
        });

        it('should respond with a HTTP OK and the updated gateway', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                ->assertOk()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', $this->gateway['id'])
                    ->where('merchant_id', $this->merchant['id'])
                    ->where('payment_type', $this->gateway['payment_type'])
                    ->where('gateway_adapter', $this->updateData['gateway_adapter'])
                    ->where('status', $this->updateData['status'])
                    ->where('created_at', $this->gateway['created_at'])
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('deleted_at', null)
                    ->missing('credentials')
                ));
        });

        describe('When additional fields are passed to the credentials field', function () {
            it('should respond with a HTTP OK and ignore extra fields in credentials', function () {
                $updateWithExtra = $this->updateData;
                $updateWithExtra['credentials']['secret_key'] = 'super-secret';

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $updateWithExtra)
                    ->assertOk()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', $this->gateway['id'])
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->gateway['payment_type'])
                        ->where('gateway_adapter', $this->updateData['gateway_adapter'])
                        ->where('status', $this->updateData['status'])
                        ->where('created_at', $this->gateway['created_at'])
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('deleted_at', null)
                        ->missing('credentials')
                    ));
            });
        });

        describe('But an active ACH Gateway already exists for the same merchant', function () {
            beforeEach(function () {
                $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->active()->make()->toArray()
                    )
                    ->assertCreated()
                    ->json();
            });

            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'An active or sandbox gateway for this payment type already exists for this merchant.',
                    ]);
            });
        });

        describe('But a sandbox ACH Gateway already exists for the same merchant', function () {
            beforeEach(function () {
                $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->sandbox()->make()->toArray()
                    )
                    ->assertCreated()
                    ->json();
            });

            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'An active or sandbox gateway for this payment type already exists for this merchant.',
                    ]);
            });
        });

        describe('And only an inactive ACH Gateway exists for the same merchant', function () {
            beforeEach(function () {
                $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->inactive()->make()->toArray()
                    )
                    ->assertCreated()
                    ->json();
            });

            it('should respond with a HTTP OK and the updated gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                    ->assertOk()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', $this->gateway['id'])
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->gateway['payment_type'])
                        ->where('gateway_adapter', $this->updateData['gateway_adapter'])
                        ->where('status', $this->updateData['status'])
                        ->where('created_at', $this->gateway['created_at'])
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('deleted_at', null)
                        ->missing('credentials')
                    ));
            });
        });
    });

    describe('When a request is made to update sandbox ACH gateway with a valid GlobalSuperAdmin API Token', function () {
        beforeEach(function () {
            $this->updateData = [
                'status' => GatewayStatus::Sandbox->value,
                'gateway_adapter' => fake()->word,
                'credentials' => ['api_key' => fake()->password(32, 32)],
            ];
        });

        it('should respond with a HTTP OK and the updated gateway', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                ->assertOk()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', $this->gateway['id'])
                    ->where('merchant_id', $this->merchant['id'])
                    ->where('payment_type', $this->gateway['payment_type'])
                    ->where('gateway_adapter', $this->updateData['gateway_adapter'])
                    ->where('status', $this->updateData['status'])
                    ->where('created_at', $this->gateway['created_at'])
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('deleted_at', null)
                    ->missing('credentials')
                ));
        });

        describe('But an active ACH Gateway already exists for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->active()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'An active or sandbox gateway for this payment type already exists for this merchant.',
                    ]);
            });
        });

        describe('But a sandbox ACH Gateway already exists for the same merchant', function () {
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
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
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

            it('should respond with a HTTP OK and the updated gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                    ->assertOk()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', $this->gateway['id'])
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->gateway['payment_type'])
                        ->where('gateway_adapter', $this->updateData['gateway_adapter'])
                        ->where('status', $this->updateData['status'])
                        ->where('created_at', $this->gateway['created_at'])
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('deleted_at', null)
                        ->missing('credentials')
                    ));
            });
        });
    });

    describe('When a request is made to update inactive ACH gateway status with a valid GlobalSuperAdmin API Token', function () {
        beforeEach(function () {
            $this->updateData = [
                'status' => GatewayStatus::Inactive->value,
                'gateway_adapter' => fake()->word,
                'credentials' => ['api_key' => fake()->password(32, 32)],
            ];
        });

        it('should respond with a HTTP OK and the updated gateway', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                ->assertOk()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', $this->gateway['id'])
                    ->where('merchant_id', $this->merchant['id'])
                    ->where('payment_type', $this->gateway['payment_type'])
                    ->where('gateway_adapter', $this->updateData['gateway_adapter'])
                    ->where('status', $this->updateData['status'])
                    ->where('created_at', $this->gateway['created_at'])
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('deleted_at', null)
                    ->missing('credentials')
                ));
        });

        describe('And an active ACH Gateway already exists for the same merchant', function () {
            beforeEach(function () {
                $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->active()->make()->toArray()
                    )
                    ->assertCreated()
                    ->json();
            });

            it('should respond with a HTTP OK and the updated gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                    ->assertOk()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', $this->gateway['id'])
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->gateway['payment_type'])
                        ->where('gateway_adapter', $this->updateData['gateway_adapter'])
                        ->where('status', $this->updateData['status'])
                        ->where('created_at', $this->gateway['created_at'])
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('deleted_at', null)
                        ->missing('credentials')
                    ));
            });
        });

        describe('And a sandbox ACH Gateway already exists for the same merchant', function () {
            beforeEach(function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        Gateway::factory()->sandbox()->make()->toArray()
                    )
                    ->assertCreated();
            });

            it('should respond with a HTTP OK and the updated gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                    ->assertOk()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', $this->gateway['id'])
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->gateway['payment_type'])
                        ->where('gateway_adapter', $this->updateData['gateway_adapter'])
                        ->where('status', $this->updateData['status'])
                        ->where('created_at', $this->gateway['created_at'])
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('deleted_at', null)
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

            it('should respond with a HTTP OK and the updated gateway', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $this->updateData)
                    ->assertOk()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', $this->gateway['id'])
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('payment_type', $this->gateway['payment_type'])
                        ->where('gateway_adapter', $this->updateData['gateway_adapter'])
                        ->where('status', $this->updateData['status'])
                        ->where('created_at', $this->gateway['created_at'])
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('deleted_at', null)
                        ->missing('credentials')
                    ));
            });
        });
    });

    describe('When a request is made to update only specific fields', function () {
        it('should update only the provided fields and keep others unchanged', function () {
            $updateData = [
                'gateway_adapter' => fake()->word,
            ];

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), $updateData)
                ->assertOk()
                ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                    ->where('id', $this->gateway['id'])
                    ->where('merchant_id', $this->merchant['id'])
                    ->where('payment_type', $this->gateway['payment_type'])
                    ->where('gateway_adapter', $updateData['gateway_adapter'])
                    ->where('status', $this->gateway['status'])
                    ->where('created_at', $this->gateway['created_at'])
                    ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ->where('deleted_at', null)
                    ->missing('credentials')
                ));
        });
    });

    describe('When a request is made to update a gateway', function () {
        describe('With an invalid payment_type property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), [
                        'payment_type' => fake()->word,
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The selected payment type is invalid.',
                        'errors' => [
                            'payment_type' => ['The selected payment type is invalid.'],
                        ],
                    ]);
            });
        });

        describe('With an invalid status property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), [
                        'status' => fake()->word,
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The selected status is invalid.',
                        'errors' => [
                            'status' => ['The selected status is invalid.'],
                        ],
                    ]);
            });
        });

        describe('With a blank gateway_adapter property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), [
                        'gateway_adapter' => '',
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The gateway adapter field is required.',
                        'errors' => [
                            'gateway_adapter' => ['The gateway adapter field is required.'],
                        ],
                    ]);
            });
        });

        describe('With a gateway_adapter property containing invalid special characters', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(
                        route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), [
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

        describe('With an empty credentials property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), [
                        'credentials' => [],
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The credentials field must have at least 1 items.',
                        'errors' => [
                            'credentials' => ['The credentials field must have at least 1 items.'],
                        ],
                    ]);
            });
        });

        describe('With a blank credentials.api_key property', function () {
            it('should respond with HTTP Unprocessable Entity', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, ['merchant' => $this->merchant['id'], 'gateway' => $this->gateway['id']]), [
                        'credentials' => ['api_key' => ''],
                    ])
                    ->assertUnprocessable()
                    ->assertJson([
                        'message' => 'The credentials.api key field is required.',
                        'errors' => [
                            'credentials.api_key' => ['The credentials.api key field is required.'],
                        ],
                    ]);
            });
        });
    });

    describe('When a request is made to update a gateway that exists but belongs to a different merchant with with a valid GlobalSuperAdmin API Token', function () {
        beforeEach(function () {
            $this->anotherMerchant = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_MERCHANT), Merchant::factory()->make()->toArray())
                ->assertCreated()
                ->json('data');

            $this->anotherGateway = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->postJson(route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->anotherMerchant['id']]), Gateway::factory()->make()->toArray())
                ->assertCreated()
                ->json('data');
        });

        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => $this->anotherGateway['id'],
                    ]),
                    ['gateway_adapter' => fake()->word]
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => "No query results for model [Gateway] {$this->anotherGateway['id']}",
                ]);
        });
    });

    describe('When a request is made to update a gateway for a non-existing merchant with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => 999999,
                        'gateway' => $this->gateway['id'],
                    ]),
                    ['gateway_adapter' => fake()->word]
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to update a non-existing gateway with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => 999999,
                    ]),
                    ['gateway_adapter' => fake()->word]
                )
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Gateway] 999999',
                ]);
        });
    });

    describe('When a request is made to update a Gateway for an invalid merchant id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, [
                    'merchant' => $invalidMerchantId,
                    'gateway' => $this->gateway['id'],
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to update a Gateway for an invalid gateway id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidGatewayId = ' '.$this->gateway['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->patchJson(route(ApiRoutes::UPDATE_GATEWAY, [
                    'merchant' => $this->merchant['id'],
                    'gateway' => $invalidGatewayId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to update a gateway with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);
            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => $this->gateway['id'],
                    ]),
                    ['gateway_adapter' => fake()->word]
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to update a gateway without an API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => $this->gateway['id'],
                    ]),
                    ['gateway_adapter' => fake()->word]
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to update a gateway with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->patchJson(
                    route(ApiRoutes::UPDATE_GATEWAY, [
                        'merchant' => $this->merchant['id'],
                        'gateway' => $this->gateway['id'],
                    ]),
                    ['gateway_adapter' => fake()->word]
                )
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
