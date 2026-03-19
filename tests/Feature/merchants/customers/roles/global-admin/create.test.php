<?php

use App\Enums\ApiRoutes;
use App\Models\Customer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;

describe('POST /api/v1/merchants/{merchant}/customers as a GlobalSuperAdmin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantsForGlobalSuperAdmin();

        // Clear the authentication guards to ensure each test is isolated
        // after making authenticated requests in setup.
        $this->app['auth']->forgetGuards();
    });

    describe('Business Customer Creation', function () {
        describe('When a request is made to create a Customer for any Merchant with a valid GlobalsuperAdmin API Token', function () {
            it('should respond with a HTTP OK and the newly created business customer', function () {
                $business = Customer::factory()->business()->state(['last_name' => null])->make()->toArray();

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $business)
                    ->assertCreated()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', fn ($id) => Str::isUlid($id))
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('type', $business['type'])
                        ->where('business_name', $business['business_name'])
                        ->where('last_name', $business['last_name'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->etc()
                    ));
            });

            describe('Without a type property', function () {
                it('should respond with HTTP Unprocessable Entity', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                            Customer::factory()->business()->state(['type' => null])->make()->toArray()
                        )
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'The type field is required.',
                            'errors' => [
                                'type' => ['The type field is required.'],
                            ],
                        ]);
                });
            });

            describe('With an invalid type property', function () {
                it('should respond with HTTP Unprocessable Entity', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                            Customer::factory()->business()->state(['type' => fake()->word()])->make()->toArray()
                        )
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'The selected type is invalid.',
                            'errors' => [
                                'type' => ['The selected type is invalid.'],
                            ],
                        ]);
                });
            });

            describe('Without a business_name property', function () {
                it('should respond with HTTP Unprocessable Entity', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                            Customer::factory()->business()->state(['business_name' => null])->make()->toArray()
                        )
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'The business name field is required when type is business.',
                        ]);
                });
            });

            describe('with a blank business_name property', function () {
                it('should respond with HTTP Unprocessable Entity', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                            Customer::factory()->business()->state(['business_name' => '  '])->make()->toArray()
                        )
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'The business name field is required when type is business.',
                        ]);
                });
            });

            describe('With a business_name containing invalid special characters', function () {
                it('should respond with HTTP 422 and a validation error', function () {
                    $businessName = fake()->company().' @!$%^&*()';

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                            Customer::factory()->business()->state(['business_name' => $businessName])->make()->toArray()
                        )
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'Business name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
                        ]);
                });
            });

            describe('with a valid address property', function () {
                it('should respond with HTTP OK and the newly created business customer with the address', function () {
                    $business = Customer::factory()->business()->withAddress()->make()->toArray();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $business)
                        ->assertCreated()
                        ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                            ->where('id', fn ($id) => Str::isUlid($id))
                            ->where('merchant_id', $this->merchant['id'])
                            ->where('type', $business['type'])
                            ->where('business_name', $business['business_name'])
                            ->where('last_name', $business['last_name'])
                            ->where('street_1', $business['street_1'])
                            ->where('street_2', $business['street_2'])
                            ->where('city', $business['city'])
                            ->where('state_province', $business['state_province'])
                            ->where('country', $business['country'])
                            ->where('postal_code', $business['postal_code'])
                            ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->etc()
                        ));
                });
            });

            describe('with an invalid address', function () {
                describe('that\'s missing the street 1 property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withAddress()->state(['street_1' => null])->make()->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The street 1 field is required when street 2 / city / state province / country / postal code is present.',
                            ]);
                    });
                });

                describe('that\'s missing the street 2 property', function () {
                    it('should respond with HTTP OK and the newly created business customer', function () {
                        $business = Customer::factory()->business()->withAddress()->state(['street_2' => null])->make()->toArray();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                $business
                            )
                            ->assertCreated()
                            ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                                ->where('id', fn ($id) => Str::isUlid($id))
                                ->where('merchant_id', $this->merchant['id'])
                                ->where('type', $business['type'])
                                ->where('business_name', $business['business_name'])
                                ->where('last_name', $business['last_name'])
                                ->where('street_1', $business['street_1'])
                                ->where('street_2', $business['street_2'])
                                ->where('city', $business['city'])
                                ->where('state_province', $business['state_province'])
                                ->where('country', $business['country'])
                                ->where('postal_code', $business['postal_code'])
                                ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                ->etc()
                            ));
                    });
                });

                describe('that\'s missing the city property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withAddress()->state(['city' => null])->make()->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The city field is required when street 1 is present.',
                            ]);
                    });
                });

                describe('that\'s missing the state_province property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withAddress()->state(['state_province' => null])->make()->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The state province field is required when street 1 is present.',
                            ]);
                    });
                });

                describe('that\'s missing the country property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withAddress()->state(['country' => null])->make()->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The country field is required when street 1 is present.',
                            ]);
                    });
                });

                describe('that\'s missing the postal_code property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withAddress()->state(['postal_code' => null])->make()->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The postal code field is required when street 1 is present.',
                            ]);
                    });
                });
            });

            describe('with a valid phone number', function () {
                it('should respond with HTTP OK and the newly created business customer with the phone number', function () {
                    $business = Customer::factory()->business()->withPhoneNumber()->make()->toArray();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $business)
                        ->assertCreated()
                        ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                            ->where('id', fn ($id) => Str::isUlid($id))
                            ->where('merchant_id', $this->merchant['id'])
                            ->where('type', $business['type'])
                            ->where('business_name', $business['business_name'])
                            ->where('phone', $business['phone'])
                            ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->etc()
                        ));
                });
            });

            describe('with an invalid phone number', function () {
                describe('that is too long', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withPhoneNumber(fake()->unique()->numerify(str_repeat('#', 21)))->make()->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The phone field must be a valid phone number. (and 1 more error)',
                            ]);
                    });
                });

                describe('that contains invalid characters', function () {
                    it('should respond with HTTP 422 and a validation error', function () {
                        collect([
                            '----++()',          // only special characters
                            '123ABC4567',        // letters included
                            '++-- 123',          // mixed invalid symbols
                            'abc-def-ghi',       // only letters with dashes
                            '$$$$14377992119',   // special characters included
                        ])->each(function ($phone) {
                            $this
                                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                                ->postJson(
                                    route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                    Customer::factory()
                                        ->business()
                                        ->withPhoneNumber($phone)
                                        ->make()
                                        ->toArray()
                                )
                                ->assertUnprocessable()
                                ->assertJson([
                                    'message' => 'The phone field format is invalid. (and 1 more error)',
                                ]);
                        });
                    });
                });

                describe('that contains multiple invalid plus sign', function () {
                    it('should respond with HTTP 422 and a validation error', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()
                                    ->business()
                                    ->withPhoneNumber('+++14377992119')
                                    ->make()
                                    ->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The phone field format is invalid.',
                            ]);
                    });
                });
            });

            describe('with a valid email address', function () {
                it('should respond with HTTP OK and the newly created business customer with the email address', function () {
                    $business = Customer::factory()->business()->withEmail()->make()->toArray();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $business)
                        ->assertCreated()
                        ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                            ->where('id', fn ($id) => Str::isUlid($id))
                            ->where('merchant_id', $this->merchant['id'])
                            ->where('type', $business['type'])
                            ->where('business_name', $business['business_name'])
                            ->where('email', $business['email'])
                            ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->etc()
                        ));
                });

                describe('that already exists but for another merchant', function () {
                    it('should respond with HTTP OK and the newly created business customer with the email address', function () {
                        $email = fake()->unique()->safeEmail();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withEmail($email)->make()->toArray()
                            )
                            ->assertCreated();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->anotherMerchant['id']]),
                                Customer::factory()->business()->withEmail($email)->make()->toArray()
                            )
                            ->assertCreated();
                    });
                });
            });

            describe('with a first name', function () {
                it('should respond with HTTP OK and the newly created customer', function () {
                    $business = Customer::factory()->business()->state(['first_name' => fake()->word()])->make()->toArray();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $business)
                        ->assertCreated()
                        ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                            ->where('id', fn ($id) => Str::isUlid($id))
                            ->where('merchant_id', $this->merchant['id'])
                            ->where('type', $business['type'])
                            ->where('business_name', $business['business_name'])
                            ->where('first_name', $business['first_name'])
                            ->where('last_name', $business['last_name'])
                            ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->etc()
                        ));
                });
            });

            describe('With a first name containing invalid special characters', function () {
                it('should respond with HTTP 422 and a validation error', function () {
                    $business = Customer::factory()->business()->state(['first_name' => fake()->firstName().' @!$%^&*()'])->make()->toArray();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $business)
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'First name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
                        ]);
                });
            });

            describe('with an invalid email address', function () {
                describe('that is not a valid email format', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withEmail(fake()->word())->make()->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The email field must be a valid email address.',
                            ]);
                    });
                });

                describe('That is a duplicate email for the same merchant', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $email = fake()->unique()->safeEmail();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withEmail($email)->make()->toArray()
                            )
                            ->assertCreated();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withEmail($email)->make()->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The email has already been taken.',
                            ]);
                    });
                });

                describe('That is a duplicate email, but in a different case, for the same merchant', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $email = fake()->unique()->safeEmail();
                        $sameEamilDifferentCase = Str::upper($email);

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withEmail($email)->make()->toArray()
                            )
                            ->assertCreated();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()->business()->withEmail(Str::upper($email))->make()->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The email has already been taken.',
                            ]);
                    });
                });
            });
        });

        describe('When a request is made to create a Customer for a non-existing merchant with a valid GlobalSuperAdmin API Token', function () {
            it('should respond with HTTP Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => 999999]), [
                        'type' => 'business',
                        'business_name' => fake()->company,
                    ])
                    ->assertNotFound()
                    ->assertJson([
                        'message' => 'No query results for model [Merchant] 999999',
                    ]);
            });
        });

        describe('When a request is made to create a Customer with an invalid API Token', function () {
            it('should respond with HTTP Unauthorized', function () {
                $nonExistentToken = Str::random(40);

                $this
                    ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                        'type' => 'business',
                        'business_name' => fake()->company,
                    ])
                    ->assertUnauthorized()
                    ->assertJson([
                        'message' => 'Unauthenticated.',
                    ]);
            });
        });

        describe('When a request is made to create a Customer without an API Token', function () {
            it('should respond with HTTP Unauthorized', function () {
                $this
                    ->withoutHeader('Authorization')
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                        'type' => 'business',
                        'business_name' => fake()->company,
                    ])
                    ->assertUnauthorized()
                    ->assertJson([
                        'message' => 'Unauthenticated.',
                    ]);
            });
        });

        describe('When a request is made to create a Customer with an invalid Authorization header', function () {
            it('should respond with HTTP Unauthorized', function () {
                $this
                    ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                        'type' => 'business',
                        'business_name' => fake()->company,
                    ])
                    ->assertUnauthorized()
                    ->assertJson([
                        'message' => 'Unauthenticated.',
                    ]);
            });
        });
    });

    describe('Individual Customer Creation', function () {
        describe('When a request is made to create a Customer for any Merchant with a valid GlobalsuperAdmin API Token', function () {
            it('should respond with a HTTP OK and the newly created individual customer', function () {
                $individual = [
                    'type' => 'individual',
                    'last_name' => fake()->word(),
                ];

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $individual)
                    ->assertCreated()
                    ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                        ->where('id', fn ($id) => Str::isUlid($id))
                        ->where('merchant_id', $this->merchant['id'])
                        ->where('type', $individual['type'])
                        ->where('last_name', $individual['last_name'])
                        ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                    ));
            });

            describe('Without a last_name property', function () {
                it('should respond with HTTP Unprocessable Entity', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                            'type' => 'individual',
                        ])
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'The last name field is required when type is individual.',
                        ]);
                });
            });

            describe('with a blank last_name property', function () {
                it('should respond with HTTP Unprocessable Entity', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                            'type' => 'individual',
                            'last_name' => '',
                        ])
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'The last name field is required when type is individual.',
                        ]);
                });
            });

            describe('With a last name containing invalid special characters', function () {
                it('should respond with HTTP 422 and a validation error', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->lastName().' @!$%^&*()',
                            ])
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'Last name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
                        ]);
                });
            });

            describe('with a first name', function () {
                it('should respond with HTTP OK and the newly created customer', function () {
                    $individual = [
                        'type' => 'individual',
                        'last_name' => fake()->word(),
                        'first_name' => fake()->word(),
                    ];

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $individual)
                        ->assertCreated()
                        ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                            ->where('id', fn ($id) => Str::isUlid($id))
                            ->where('merchant_id', $this->merchant['id'])
                            ->where('type', $individual['type'])
                            ->where('last_name', $individual['last_name'])
                            ->where('first_name', $individual['first_name'])
                            ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ));
                });
            });

            describe('With a first name containing invalid special characters', function () {
                it('should respond with HTTP 422 and a validation error', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'first_name' => fake()->firstName().' @!$%^&*()',
                            ])
                        ->assertUnprocessable()
                        ->assertJson([
                            'message' => 'First name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
                        ]);
                });
            });

            describe('with a valid address property', function () {
                it('should respond with HTTP OK and the newly created individual customer with the address', function () {
                    $individual = [
                        'type' => 'individual',
                        'last_name' => fake()->word(),
                        'street_1' => fake()->streetAddress(),
                        'street_2' => fake()->secondaryAddress(),
                        'city' => fake()->city(),
                        'state_province' => fake()->state(),
                        'country' => fake()->country(),
                        'postal_code' => fake()->postcode(),
                    ];

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $individual)
                        ->assertCreated()
                        ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                            ->where('id', fn ($id) => Str::isUlid($id))
                            ->where('merchant_id', $this->merchant['id'])
                            ->where('type', $individual['type'])
                            ->where('last_name', $individual['last_name'])
                            ->where('street_1', $individual['street_1'])
                            ->where('street_2', $individual['street_2'])
                            ->where('city', $individual['city'])
                            ->where('state_province', $individual['state_province'])
                            ->where('country', $individual['country'])
                            ->where('postal_code', $individual['postal_code'])
                            ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ));
                });
            });

            describe('with an invalid address', function () {
                describe('that\'s missing the street 1 property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'street_2' => fake()->secondaryAddress(),
                                'city' => fake()->city(),
                                'state_province' => fake()->state(),
                                'country' => fake()->country(),
                                'postal_code' => fake()->postcode(),
                            ])
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The street 1 field is required when street 2 / city / state province / country / postal code is present.',
                            ]);
                    });
                });

                describe('that\'s missing the street 2 property', function () {
                    it('should respond with HTTP OK and the newly created individual customer', function () {
                        $individual = Customer::factory()->individual()->withAddress()->state(['street_2' => null])->make()->toArray();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                $individual
                            )
                            ->assertCreated()
                            ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                                ->where('id', fn ($id) => Str::isUlid($id))
                                ->where('merchant_id', $this->merchant['id'])
                                ->where('type', $individual['type'])
                                ->where('business_name', $individual['business_name'])
                                ->where('last_name', $individual['last_name'])
                                ->where('street_1', $individual['street_1'])
                                ->where('street_2', $individual['street_2'])
                                ->where('city', $individual['city'])
                                ->where('state_province', $individual['state_province'])
                                ->where('country', $individual['country'])
                                ->where('postal_code', $individual['postal_code'])
                                ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                                ->etc()
                            ));
                    });
                });

                describe('that\'s missing the city property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'street_1' => fake()->streetAddress(),
                                'street_2' => fake()->secondaryAddress(),
                                'state_province' => fake()->state(),
                                'country' => fake()->country(),
                                'postal_code' => fake()->postcode(),
                            ])
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The city field is required when street 1 is present.',
                            ]);
                    });
                });

                describe('that\'s missing the state_province property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'street_1' => fake()->streetAddress(),
                                'street_2' => fake()->secondaryAddress(),
                                'city' => fake()->city(),
                                'country' => fake()->country(),
                                'postal_code' => fake()->postcode(),
                            ])
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The state province field is required when street 1 is present.',
                            ]);
                    });
                });

                describe('that\'s missing the country property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'street_1' => fake()->streetAddress(),
                                'street_2' => fake()->secondaryAddress(),
                                'city' => fake()->city(),
                                'state_province' => fake()->state(),
                                'postal_code' => fake()->postcode(),
                            ])
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The country field is required when street 1 is present.',
                            ]);
                    });
                });

                describe('that\'s missing the postal_code property', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->regexify('[A-Za-z0-9]+[ _-#]?[A-Za-z0-9]+'),
                                'street_1' => fake()->streetAddress(),
                                'street_2' => fake()->secondaryAddress(),
                                'city' => fake()->city(),
                                'state_province' => fake()->state(),
                                'country' => fake()->country(),
                            ])
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The postal code field is required when street 1 is present.',
                            ]);
                    });
                });
            });

            describe('with a valid phone number', function () {
                it('should respond with HTTP OK and the newly created individual customer with the phone number', function () {
                    $individual = Customer::factory()->individual()->withPhoneNumber()->make()->toArray();

                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $individual)
                        ->assertCreated()
                        ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                            ->where('id', fn ($id) => Str::isUlid($id))
                            ->where('merchant_id', $this->merchant['id'])
                            ->where('type', $individual['type'])
                            ->where('last_name', $individual['last_name'])
                            ->where('phone', $individual['phone'])
                            ->where('country', $individual['country'])
                            ->where('postal_code', $individual['postal_code'])
                            ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->etc()
                        ));
                });
            });

            describe('with an invalid phone number', function () {
                describe('that is too long', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'phone' => fake()->unique()->numerify(str_repeat('#', 21)),
                            ])
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The phone field must be a valid phone number. (and 1 more error)',
                            ]);
                    });
                });

                describe('that contains invalid characters', function () {
                    it('should respond with HTTP 422 and a validation error', function () {
                        collect([
                            '----++()',          // only special characters
                            '123ABC4567',        // letters included
                            '++-- 123',          // mixed invalid symbols
                            'abc-def-ghi',       // only letters with dashes
                            '$$$$14377992119',   // special characters included
                        ])->each(function ($phone) {
                            $this
                                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                                ->postJson(
                                    route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                    Customer::factory()
                                        ->individual()
                                        ->withPhoneNumber($phone)
                                        ->make()
                                        ->toArray()
                                )
                                ->assertUnprocessable()
                                ->assertJson([
                                    'message' => 'The phone field format is invalid. (and 1 more error)',
                                ]);
                        });
                    });
                });

                describe('that contains multiple invalid plus sign', function () {
                    it('should respond with HTTP 422 and a validation error', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                Customer::factory()
                                    ->individual()
                                    ->withPhoneNumber('+++11111111111')
                                    ->make()
                                    ->toArray()
                            )
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The phone field format is invalid.',
                            ]);
                    });
                });
            });

            describe('with a valid email address', function () {
                it('should respond with HTTP OK and the newly created individual customer with the email address', function () {
                    $individual = [
                        'type' => 'individual',
                        'last_name' => fake()->word(),
                        'email' => fake()->unique()->safeEmail(),
                    ];
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), $individual)
                        ->assertCreated()
                        ->assertJson(fn (AssertableJson $json) => $json->has('data', fn (AssertableJson $data) => $data
                            ->where('id', fn ($id) => Str::isUlid($id))
                            ->where('merchant_id', $this->merchant['id'])
                            ->where('type', $individual['type'])
                            ->where('last_name', $individual['last_name'])
                            ->where('email', $individual['email'])
                            ->where('created_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                            ->where('updated_at', fn ($ts) => Carbon::parse($ts)->betweenIncluded(now()->subSeconds(2), now()))
                        ));
                });

                describe('that already exists but for another merchant', function () {
                    it('should respond with HTTP OK and the newly created individual customer with the email address', function () {
                        $email = fake()->unique()->safeEmail();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'email' => $email,
                            ])
                            ->assertCreated();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->anotherMerchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'email' => Str::upper($email),
                            ])
                            ->assertCreated();
                    });
                });
            });

            describe('with an invalid email address', function () {
                describe('that is not a valid email format', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'email' => fake()->word(),
                            ])
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The email field must be a valid email address.',
                            ]);
                    });
                });

                describe('That is a duplicate email for the same merchant', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $email = fake()->unique()->safeEmail();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'email' => $email,
                            ])
                            ->assertCreated();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'email' => $email,
                            ])
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The email has already been taken.',
                            ]);
                    });
                });

                describe('That is a duplicate email, but in a different case, for the same merchant', function () {
                    it('should respond with HTTP Unprocessable Entity', function () {
                        $email = fake()->unique()->safeEmail();
                        $sameEamilDifferentCase = Str::upper($email);

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'email' => $email,
                            ])
                            ->assertCreated();

                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]), [
                                'type' => 'individual',
                                'last_name' => fake()->word(),
                                'email' => $sameEamilDifferentCase,
                            ])
                            ->assertUnprocessable()
                            ->assertJson([
                                'message' => 'The email has already been taken.',
                            ]);
                    });
                });
            });
        });

        describe('When a request is made to create a Customer for a non-existing merchant with a valid GlobalSuperAdmin API Token', function () {
            it('should respond with HTTP Not Found', function () {
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => 999999]), [
                        'type' => 'individual',
                        'last_name' => fake()->word(),
                    ])
                    ->assertNotFound()
                    ->assertJson([
                        'message' => 'No query results for model [Merchant] 999999',
                    ]);
            });
        });

        describe('When a request is made to create a customer for an invalid merchant id with a valid GlobalSuperAdmin API Token', function () {
            it('should respond with HTTP Not Found', function () {
                $invalidMerchantId = ' '.$this->merchant['id'].' ';

                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, [
                        'merchant' => $invalidMerchantId,
                    ]))
                    ->assertNotFound();
            });
        });

        describe('When a request is made to create a Customer with an invalid API Token', function () {
            it('should respond with HTTP Unauthorized', function () {
                $nonExistentToken = Str::random(40);

                $this
                    ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => 999999]), [
                        'type' => 'individual',
                        'last_name' => fake()->word(),
                    ])
                    ->assertUnauthorized()
                    ->assertJson([
                        'message' => 'Unauthenticated.',
                    ]);
            });
        });

        describe('When a request is made to create a Customer without an API Token', function () {
            it('should respond with HTTP Unauthorized', function () {
                $this
                    ->withoutHeader('Authorization')
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => 999999]), [
                        'type' => 'individual',
                        'last_name' => fake()->word(),
                    ])
                    ->assertUnauthorized()
                    ->assertJson([
                        'message' => 'Unauthenticated.',
                    ]);
            });
        });

        describe('When a request is made to create a Customer with an invalid Authorization header', function () {
            it('should respond with HTTP Unauthorized', function () {
                $this
                    ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                    ->postJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => 999999]), [
                        'type' => 'individual',
                        'last_name' => fake()->word(),
                    ])
                    ->assertUnauthorized()
                    ->assertJson([
                        'message' => 'Unauthenticated.',
                    ]);
            });
        });
    });
});
