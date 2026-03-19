<?php

use App\Enums\ApiRoutes;
use App\Enums\GatewayPaymentType;
use App\Enums\GatewayStatus;
use App\Models\Gateway;
use Illuminate\Support\Str;

describe('GET /merchants/{merchant}/gateways as a GlobalSuperAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantsForGlobalSuperAdmin();

        $this->gateways = [];
        Gateway::factory()
            ->count(15)
            ->make()
            ->each(function ($gateway) {
                $this->gateways[] = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(
                        route(ApiRoutes::CREATE_GATEWAY, ['merchant' => $this->merchant['id']]),
                        $gateway->toArray()
                    )
                    ->assertCreated()
                    ->json('data');
            });

        // Reverse to match latest created first ordering
        $this->gateways = collect($this->gateways)->map(function ($gateway) {
            $gateway['deleted_at'] = null;

            return $gateway;
        })->sortBy('id', descending: true)->values()->toArray();

        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made to list gateways for a merchant with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP OK and a list of all gateways', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $this->merchant['id']]))
                ->assertOk()
                ->assertExactJson(['data' => $this->gateways]);
        });
    });

    describe('When a request is made to list gateways filtered by payment_type', function () {
        describe('With ACH payment type filter', function () {
            beforeEach(function () {
                $this->filteredGateways = collect($this->gateways)
                    ->filter(fn ($gateway) => strtolower($gateway['payment_type']) === strtolower(GatewayPaymentType::ACH->value))
                    ->values()
                    ->toArray();
            });

            it('should respond with HTTP OK and gateways matching ACH payment type', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'payment_type' => GatewayPaymentType::ACH,
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => $this->filteredGateways]);
            });

            describe('And payment type filter value is in lowercase', function () {
                it('should respond with HTTP OK and gateways matching ACH payment type', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                            'merchant' => $this->merchant['id'],
                            'payment_type' => strtolower(GatewayPaymentType::ACH->value),
                        ]))
                        ->assertOk()
                        ->assertExactJson(['data' => $this->filteredGateways]);
                });
            });
        });

        describe('With invalid payment type filter value', function () {
            it('should respond with HTTP OK and empty list', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'payment_type' => fake()->word(),
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => []]);
            });
        });

        describe('With blank payment type filter value', function () {
            it('should respond with HTTP OK and empty list', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'payment_type' => '',
                    ]))
                    ->assertOk()
                    ->assertJson([]);
            });
        });
    });

    describe('When a request is made to list gateways filtered by status', function () {
        describe('With Active status filter', function () {
            beforeEach(function () {
                $this->activeGateways = collect($this->gateways)
                    ->filter(fn ($gateway) => strtolower($gateway['status']) === strtolower(GatewayStatus::Active->value))
                    ->values()
                    ->toArray();
            });

            it('should respond with HTTP OK and gateways matching active status', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'status' => GatewayStatus::Active,
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => $this->activeGateways]);
            });

            describe('And status filter value is in lowercase', function () {
                it('should respond with HTTP OK and gateways matching active status', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                            'merchant' => $this->merchant['id'],
                            'status' => strtolower(GatewayStatus::Active->value),
                        ]))
                        ->assertOk()
                        ->assertExactJson(['data' => $this->activeGateways]);
                });
            });

            describe('And status filter value is in uppercase', function () {
                it('should respond with HTTP OK and gateways matching active status', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                            'merchant' => $this->merchant['id'],
                            'status' => strtoupper(GatewayStatus::Active->value),
                        ]))
                        ->assertOk()
                        ->assertExactJson(['data' => $this->activeGateways]);
                });
            });
        });

        describe('With Sandbox status filter', function () {
            beforeEach(function () {
                $this->sandboxGateways = collect($this->gateways)
                    ->filter(fn ($gateway) => strtolower($gateway['status']) === strtolower(GatewayStatus::Sandbox->value))
                    ->values()
                    ->toArray();
            });

            it('should respond with HTTP OK and gateways matching sandbox status', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'status' => GatewayStatus::Sandbox,
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => $this->sandboxGateways]);
            });

            describe('And status filter value is in lowercase', function () {
                it('should respond with HTTP OK and gateways matching sandbox status', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                            'merchant' => $this->merchant['id'],
                            'status' => strtolower(GatewayStatus::Sandbox->value),
                        ]))
                        ->assertOk()
                        ->assertExactJson(['data' => $this->sandboxGateways]);
                });
            });

            describe('And status filter value is in uppercase', function () {
                it('should respond with HTTP OK and gateways matching sandbox status', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                            'merchant' => $this->merchant['id'],
                            'status' => strtoupper(GatewayStatus::Sandbox->value),
                        ]))
                        ->assertOk()
                        ->assertExactJson(['data' => $this->sandboxGateways]);
                });
            });
        });

        describe('With Inactive status filter', function () {
            beforeEach(function () {
                $this->inactiveGateways = collect($this->gateways)
                    ->filter(fn ($gateway) => strtolower($gateway['status']) === strtolower(GatewayStatus::Inactive->value))
                    ->values()
                    ->toArray();
            });

            it('should respond with HTTP OK and gateways matching inactive status', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'status' => GatewayStatus::Inactive,
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => $this->inactiveGateways]);
            });

            describe('And status filter value is in lowercase', function () {
                it('should respond with HTTP OK and gateways matching inactive status', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                            'merchant' => $this->merchant['id'],
                            'status' => strtolower(GatewayStatus::Inactive->value),
                        ]))
                        ->assertOk()
                        ->assertExactJson(['data' => $this->inactiveGateways]);
                });
            });

            describe('And status filter value is in uppercase', function () {
                it('should respond with HTTP OK and gateways matching inactive status', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                            'merchant' => $this->merchant['id'],
                            'status' => strtoupper(GatewayStatus::Inactive->value),
                        ]))
                        ->assertOk()
                        ->assertExactJson(['data' => $this->inactiveGateways]);
                });
            });
        });

        describe('With invalid status filter value', function () {
            it('should respond with HTTP OK and empty list', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'status' => fake()->word(),
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => []]);
            });
        });

        describe('With blank status filter value', function () {
            it('should respond with HTTP OK and empty list', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'status' => '',
                    ]))
                    ->assertOk()
                    ->assertJson([]);
            });
        });
    });

    describe('When a request is made to list gateways filtered by both payment_type and status', function () {
        describe('With ACH payment type and Active status', function () {
            beforeEach(function () {
                $this->filteredGateways = collect($this->gateways)
                    ->filter(fn ($gateway) => strtolower($gateway['payment_type']) === strtolower(GatewayPaymentType::ACH->value) &&
                        strtolower($gateway['status']) === strtolower(GatewayStatus::Active->value)
                    )
                    ->values()
                    ->toArray();
            });

            it('should respond with HTTP OK and gateways matching both filters', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'payment_type' => GatewayPaymentType::ACH->value,
                        'status' => GatewayStatus::Active->value,
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => $this->filteredGateways]);
            });
        });

        describe('With ACH payment type and Sandbox status', function () {
            beforeEach(function () {
                $this->filteredGateways = collect($this->gateways)
                    ->filter(fn ($gateway) => strtolower($gateway['payment_type']) === strtolower(GatewayPaymentType::ACH->value) &&
                        strtolower($gateway['status']) === strtolower(GatewayStatus::Sandbox->value)
                    )
                    ->values()
                    ->toArray();
            });

            it('should respond with HTTP OK and gateways matching both filters', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'payment_type' => GatewayPaymentType::ACH->value,
                        'status' => GatewayStatus::Sandbox->value,
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => $this->filteredGateways]);
            });
        });

        describe('With ACH payment type and Inactive status', function () {
            beforeEach(function () {
                $this->filteredGateways = collect($this->gateways)
                    ->filter(fn ($gateway) => strtolower($gateway['payment_type']) === strtolower(GatewayPaymentType::ACH->value) &&
                        strtolower($gateway['status']) === strtolower(GatewayStatus::Inactive->value)
                    )
                    ->values()
                    ->toArray();
            });

            it('should respond with HTTP OK and gateways matching both filters', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'payment_type' => GatewayPaymentType::ACH->value,
                        'status' => GatewayStatus::Inactive->value,
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => $this->filteredGateways]);
            });
        });

        describe('With valid payment type but invalid status', function () {
            it('should respond with HTTP OK and empty list', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'payment_type' => GatewayPaymentType::ACH->value,
                        'status' => fake()->word(),
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => []]);
            });
        });

        describe('With valid status but invalid payment type', function () {
            it('should respond with HTTP OK and empty list', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                        'merchant' => $this->merchant['id'],
                        'payment_type' => fake()->word(),
                        'status' => GatewayStatus::Active->value,
                    ]))
                    ->assertOk()
                    ->assertExactJson(['data' => []]);
            });
        });
    });

    describe('When a request is made to list gateways for a non-existing merchant', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => 999999]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to list a Gateway for an invalid merchant id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_GATEWAYS, [
                    'merchant' => $invalidMerchantId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made with invalid authentication', function () {
        describe('With an invalid API Token', function () {
            it('should respond with HTTP Unauthorized', function () {
                $nonExistentToken = Str::random(40);
                $this
                    ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $this->merchant['id']]))
                    ->assertUnauthorized()
                    ->assertJson([
                        'message' => 'Unauthenticated.',
                    ]);
            });
        });

        describe('Without an API Token', function () {
            it('should respond with HTTP Unauthorized', function () {
                $this
                    ->withoutHeader('Authorization')
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $this->merchant['id']]))
                    ->assertUnauthorized()
                    ->assertJson([
                        'message' => 'Unauthenticated.',
                    ]);
            });
        });

        describe('With an invalid Authorization header', function () {
            it('should respond with HTTP Unauthorized', function () {
                $this
                    ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_GATEWAYS, ['merchant' => $this->merchant['id']]))
                    ->assertUnauthorized()
                    ->assertJson([
                        'message' => 'Unauthenticated.',
                    ]);
            });
        });
    });
});
