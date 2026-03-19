<?php

use App\Enums\ApiRoutes;
use App\Models\Customer;
use Illuminate\Support\Str;

describe('GET /merchants/{merchant}/customers as a Super Global Admin', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantsForGlobalSuperAdmin();

        $this->customers = [];
        Customer::factory()
            ->count(56)
            ->make()
            ->each(function ($customer) {
                array_push(
                    $this->customers,
                    $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->postJson(
                            route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                            [
                                ...$customer->toArray(),
                                'email' => fake()->unique()->safeEmail(),
                                'first_name' => generateValidText(),
                                'last_name' => generateValidText(),
                            ],
                        )
                        ->assertCreated()
                        ->json('data')
                );
            });

        // Reverse to match latest created first ordering
        $this->customers = collect($this->customers)->sortBy('id', descending: true)->values()->toArray();

        // Clear the authentication guards to ensure each test is isolated
        // after making authenticated requests in setup.
        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made list the customers for any Merchant with a valid GlobalsuperAdmin API Token', function () {
        it('should list the first page of 25 customers sorted by id in descending order', function () {
            $page = collect($this->customers)->take(25)->values()->toArray();
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_CUSTOMERS, ['merchant' => $this->merchant['id']]))
                ->assertOk()
                ->assertJson(['data' => $page]);
        });

        describe('And a sort parameter requesting to sort by id in an ascending order', function () {
            it('should list the first page of customers sorted by id in ascending order', function () {
                $page = collect($this->customers)->sortBy('id')->take(25)->values()->toArray();
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                        'merchant' => $this->merchant['id'],
                        'sort' => 'id_asc',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And a sort parameter requesting to sort by id in an descending order', function () {
            it('should list the first page of 25 customers sorted by id in descending order', function () {
                $page = collect($this->customers)->take(25)->values()->toArray();
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                        'merchant' => $this->merchant['id'],
                        'sort' => 'id_desc',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And a sort parameter requesting to sort by email in an ascending order', function () {
            it('should list the first page of customers sorted by email in ascending order', function () {
                $page = collect($this->customers)->sortBy('email')->take(25)->values()->toArray();
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                        'merchant' => $this->merchant['id'],
                        'sort' => 'email_asc',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And a sort parameter requesting to sort by last name in an descending order', function () {
            it('should list the first page of 25 customers sorted by last name in descending order', function () {
                $page = collect($this->customers)->sortBy('last_name', descending: true)->take(25)->values()->toArray();
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                        'merchant' => $this->merchant['id'],
                        'sort' => 'last_name_desc',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And a sort parameter requesting to sort by last name in an ascending order', function () {
            it('should list the first page of customers sorted by last name in ascending order', function () {
                $page = collect($this->customers)->sortBy('last_name')->take(25)->values()->toArray();
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                        'merchant' => $this->merchant['id'],
                        'sort' => 'last_name_asc',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And a sort parameter requesting to sort by first name in an descending order', function () {
            it('should list the first page of 25 customers sorted by first name in descending order', function () {
                $page = collect($this->customers)->sortBy('first_name', descending: true)->take(25)->values()->toArray();
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                        'merchant' => $this->merchant['id'],
                        'sort' => 'first_name_desc',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And a sort parameter requesting to sort by first name in an ascending order', function () {
            it('should list the first page of customers sorted by first name in ascending order', function () {
                $page = collect($this->customers)->sortBy('first_name')->take(25)->values()->toArray();
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                        'merchant' => $this->merchant['id'],
                        'sort' => 'first_name_asc',
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });
        });

        describe('And a page query string explicity specifying', function () {
            describe('the first page', function () {
                it('should list the first page of 25 customers sorted by id in descending order', function () {
                    $page = collect($this->customers)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'page' => 1,
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });

                describe('And a sort parameter requesting to sort by id in an ascending order', function () {
                    it('should list the first page of 25 customers sorted by id in ascending order', function () {
                        $page = collect($this->customers)->sortBy('id')->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 1,
                                'sort' => 'id_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by id in an descending order', function () {
                    it('should list the first page of 25 customers sorted by id in descending order', function () {
                        $page = collect($this->customers)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 1,
                                'sort' => 'id_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an ascending order', function () {
                    it('should list the first page of customers sorted by email in ascending order', function () {
                        $page = collect($this->customers)->sortBy('email')->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 1,
                                'sort' => 'email_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an descending order', function () {
                    it('should list the first page of 25 customers sorted by email in descending order', function () {
                        $page = collect($this->customers)->sortBy('email', descending: true)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 1,
                                'sort' => 'email_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an ascending order', function () {
                    it('should list the first page of customers sorted by last name in ascending order', function () {
                        $page = collect($this->customers)->sortBy('last_name')->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 1,
                                'sort' => 'last_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an descending order', function () {
                    it('should list the first page of 25 customers sorted by last name in descending order', function () {
                        $page = collect($this->customers)->sortBy('last_name', descending: true)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 1,
                                'sort' => 'last_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an ascending order', function () {
                    it('should list the first page of customers sorted by first name in ascending order', function () {
                        $page = collect($this->customers)->sortBy('first_name')->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 1,
                                'sort' => 'first_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an descending order', function () {
                    it('should list the first page of 25 customers sorted by first name in descending order', function () {
                        $page = collect($this->customers)->sortBy('first_name', descending: true)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 1,
                                'sort' => 'first_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });
            });

            describe('second page', function () {
                it('should list the second page of 25 customers sorted by id in descending order', function () {
                    $page = collect($this->customers)->skip(25)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'page' => 2,
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });

                describe('And a sort parameter requesting to sort by id in an ascending order', function () {
                    it('should list the second page of 25 customers sorted by id in ascending order', function () {
                        $page = collect($this->customers)->sortBy('id')->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 2,
                                'sort' => 'id_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by id in an descending order', function () {
                    it('should list the second page of 25 customers sorted by id in descending order', function () {
                        $page = collect($this->customers)->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 2,
                                'sort' => 'id_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an ascending order', function () {
                    it('should list the second page of customers sorted by email in ascending order', function () {
                        $page = collect($this->customers)->sortBy('email')->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 2,
                                'sort' => 'email_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an descending order', function () {
                    it('should list the second page of 25 customers sorted by email in descending order', function () {
                        $page = collect($this->customers)->sortBy('email', descending: true)->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 2,
                                'sort' => 'email_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an ascending order', function () {
                    it('should list the second page of 25 customers sorted by last name in ascending order', function () {
                        $page = collect($this->customers)->sortBy('last_name')->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 2,
                                'sort' => 'last_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an descending order', function () {
                    it('should list the second page of 25 customers sorted by last name in descending order', function () {
                        $page = collect($this->customers)->sortBy('last_name', descending: true)->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 2,
                                'sort' => 'last_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an ascending order', function () {
                    it('should list the second page of 25 customers sorted by first name in ascending order', function () {
                        $page = collect($this->customers)->sortBy('first_name')->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 2,
                                'sort' => 'first_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an descending order', function () {
                    it('should list the second page of 25 customers sorted by first name in descending order', function () {
                        $page = collect($this->customers)->sortBy('first_name', descending: true)->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 2,
                                'sort' => 'first_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });
            });

            describe('the last page', function () {
                it('should list the last page of up to 25 customers', function () {
                    $page = collect($this->customers)->skip(50)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'page' => 3,
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });

                describe('And a sort parameter requesting to sort by id in an ascending order', function () {
                    it('should list the last page of up to 25 customers by id in ascending order', function () {
                        $page = collect($this->customers)->sortBy('id')->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 3,
                                'sort' => 'id_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by id in an descending order', function () {
                    it('should list the last page of up to 25 customers by id in descending order', function () {
                        $page = collect($this->customers)->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 3,
                                'sort' => 'id_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an ascending order', function () {
                    it('should list the last page of up to 25 customers sorted by email in ascending order', function () {
                        $page = collect($this->customers)->sortBy('email')->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 3,
                                'sort' => 'email_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an descending order', function () {
                    it('should list the last page of up to 25 customers sorted by email in descending order', function () {
                        $page = collect($this->customers)->sortBy('email', descending: true)->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 3,
                                'sort' => 'email_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an ascending order', function () {
                    it('should list the last page of up to 25 customers sorted by last_name in ascending order', function () {
                        $page = collect($this->customers)->sortBy('last_name')->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 3,
                                'sort' => 'last_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an descending order', function () {
                    it('should list the last page of up to 25 customers sorted by last name in descending order', function () {
                        $page = collect($this->customers)->sortBy('last_name', descending: true)->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 3,
                                'sort' => 'last_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an ascending order', function () {
                    it('should list the last page of up to 25 customers sorted by last_name in ascending order', function () {
                        $page = collect($this->customers)->sortBy('first_name')->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 3,
                                'sort' => 'first_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an descending order', function () {
                    it('should list the last page of up to 25 customers sorted by first name in descending order', function () {
                        $page = collect($this->customers)->sortBy('first_name', descending: true)->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'page' => 3,
                                'sort' => 'first_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });
            });

            describe('a non-existent page number', function () {
                it('should return an empty data set', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'page' => 100,
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => []]);
                });
            });

        });

        describe('And a search parameter is specified', function () {
            beforeEach(function () {
                $this->searchTerm = 'xenomorph';
                $this->searchResults = [];

                Customer::factory()
                    ->count(56)
                    ->make()
                    ->each(function ($customer) {
                        $this->searchResults[] = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->postJson(
                                route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]),
                                [
                                    ...$customer->toArray(),
                                    'email' => $this->searchTerm.fake()->unique()->numerify(str_repeat('#', 5)).'@'.fake()->word().'.com',
                                    'first_name' => generateValidText().' '.strtoupper($this->searchTerm),
                                    'last_name' => ucfirst(strtolower($this->searchTerm)).' '.generateValidText(),
                                    'business_name' => generateValidText().' '.strtolower($this->searchTerm).' '.generateValidText(),
                                ],
                            )
                            ->assertCreated()
                            ->json('data');
                    });

                // Reverse to match latest created first ordering
                $this->searchResults = collect($this->searchResults)->sortBy('id', descending: true)->values()->toArray();
            });

            it('should list the first page of 25 customers that match the search string, sorted by id in descending order', function () {
                $page = collect($this->searchResults)->take(25)->values()->toArray();
                $this
                    ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                    ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                        'merchant' => $this->merchant['id'],
                        'search' => $this->searchTerm,
                    ]))
                    ->assertOk()
                    ->assertJson(['data' => $page]);
            });

            describe('And a sort parameter requesting to sort by id in an ascending order', function () {
                it('should list the first page of 25 customers that match the search string, sorted by id in ascending order', function () {
                    $page = collect($this->searchResults)->sortBy('id')->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'sort' => 'id_asc',
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('And a sort parameter requesting to sort by id in an descending order', function () {
                it('should list the first page of 25 customers that match the search string, sorted by id in descending order', function () {
                    $page = collect($this->searchResults)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'sort' => 'id_desc',
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('And a sort parameter requesting to sort by email in an ascending order', function () {
                it('should list the first page of 25 customers sorted by email in ascending order', function () {
                    $page = collect($this->searchResults)->sortBy('email')->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'sort' => 'email_asc',
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('And a sort parameter requesting to sort by email in an descending order', function () {
                it('should list the first page of 25 customers sorted by email in descending order', function () {
                    $page = collect($this->searchResults)->sortBy('email', descending: true)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'sort' => 'email_desc',
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('And a sort parameter requesting to sort by last name in an ascending order', function () {
                it('should list the first page of 25 customers sorted by last name in ascending order', function () {
                    $page = collect($this->searchResults)->sortBy('last_name')->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'sort' => 'last_name_asc',
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('And a sort parameter requesting to sort by last name in an descending order', function () {
                it('should list the first page of 25 customers sorted by last name in descending order', function () {
                    $page = collect($this->searchResults)->sortBy('last_name', descending: true)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'sort' => 'last_name_desc',
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('And a sort parameter requesting to sort by first name in an ascending order', function () {
                it('should list the last page of up to 25 customers sorted by first name in ascending order', function () {
                    $page = collect($this->searchResults)->sortBy('first_name')->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'sort' => 'first_name_asc',
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('And a sort parameter requesting to sort by first name in an descending order', function () {
                it('should list the first page of 25 customers sorted by first name in descending order', function () {
                    $page = collect($this->searchResults)->sortBy('first_name', descending: true)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'sort' => 'first_name_desc',
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('And a page query string explicity specifying the first page', function () {
                it('should list the first page of 25 customers that match the search string, sorted by id in descending order', function () {
                    $page = collect($this->searchResults)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'page' => 1,
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });

                describe('And a sort parameter requesting to sort by id in an ascending order', function () {
                    it('should list the first page of 25 customers that match the search string, sorted by id in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('id')->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 1,
                                'sort' => 'id_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by id in an descending order', function () {
                    it('should list the first page of 25 customers that match the search string, sorted by id in descending order', function () {
                        $page = collect($this->searchResults)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 1,
                                'sort' => 'id_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an ascending order', function () {
                    it('should list the first page of 25 customers sorted by email in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('email')->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 1,
                                'sort' => 'email_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an descending order', function () {
                    it('should list the first page of 25 customers sorted by email in descending order', function () {
                        $page = collect($this->searchResults)->sortBy('email', descending: true)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 1,
                                'sort' => 'email_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an ascending order', function () {
                    it('should list the first page of 25 customers sorted by last name in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('last_name')->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 1,
                                'sort' => 'last_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an descending order', function () {
                    it('should list the first page of 25 customers sorted by last name in descending order', function () {
                        $page = collect($this->searchResults)->sortBy('last_name', descending: true)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 1,
                                'sort' => 'last_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an ascending order', function () {
                    it('should list the first page of 25 customers sorted by first name in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('first_name')->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 1,
                                'sort' => 'first_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an descending order', function () {
                    it('should list the first page of 25 customers sorted by first name in descending order', function () {
                        $page = collect($this->searchResults)->sortBy('first_name', descending: true)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 1,
                                'sort' => 'first_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });
            });

            describe('And a page query string explicity specifying the second page', function () {
                it('should list the second page of 25 customers that match the search string, sorted by id in descending order', function () {
                    $page = collect($this->searchResults)->skip(25)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'page' => 2,
                        ]))

                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });

                describe('And a sort parameter requesting to sort by id in an ascending order', function () {
                    it('should list the second page of 25 customers that match the search string, sorted by id in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('id')->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 2,
                                'sort' => 'id_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by id in an descending order', function () {
                    it('should list the second page of 25 customers that match the search string, sorted by id in descending order', function () {
                        $page = collect($this->searchResults)->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 2,
                                'sort' => 'id_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an ascending order', function () {
                    it('should list the second page of 25 customers sorted by email in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('email')->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 2,
                                'sort' => 'email_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an descending order', function () {
                    it('should list the second page of 25 customers sorted by email in descending order', function () {
                        $page = collect($this->searchResults)->sortBy('email', descending: true)->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 2,
                                'sort' => 'email_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an ascending order', function () {
                    it('should list the second page of 25 customers sorted by last_name in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('last_name')->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 2,
                                'sort' => 'last_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an descending order', function () {
                    it('should list the second page of 25 customers sorted by last name in descending order', function () {
                        $page = collect($this->searchResults)->sortBy('last_name', descending: true)->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 2,
                                'sort' => 'last_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an ascending order', function () {
                    it('should list the second page of 25 customers sorted by first_name in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('first_name')->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 2,
                                'sort' => 'first_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an descending order', function () {
                    it('should list the second page of 25 customers sorted by first name in descending order', function () {
                        $page = collect($this->searchResults)->sortBy('first_name', descending: true)->skip(25)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 2,
                                'sort' => 'first_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });
            });

            describe('And a page query string explicity specifying the last page', function () {
                it('should list the last page of up to 25 customers that match the search string, sorted by id in descending order', function () {
                    $page = collect($this->searchResults)->skip(50)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'page' => 3,
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });

                describe('And a sort parameter requesting to sort by id in an ascending order', function () {
                    it('should list the last page of up to 25 customers that match the search string, sorted by id in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('id')->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 3,
                                'sort' => 'id_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by id in an descending order', function () {
                    it('should list the last page of up to 25 customers that match the search string, sorted by id in descending order', function () {
                        $page = collect($this->searchResults)->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 3,
                                'sort' => 'id_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an ascending order', function () {
                    it('should list the last page of up to 25 customers sorted by email in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('email')->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 3,
                                'sort' => 'email_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by email in an descending order', function () {
                    it('should list the last page of up to 25 customers sorted by email in descending order', function () {
                        $page = collect($this->searchResults)->sortBy('email', descending: true)->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 3,
                                'sort' => 'email_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an ascending order', function () {
                    it('should list the last page of up to 25 customers sorted by last name in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('last_name')->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 3,
                                'sort' => 'last_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by last name in an descending order', function () {
                    it('should list the last page of up to 25 customers sorted by last name in descending order', function () {
                        $page = collect($this->searchResults)->sortBy('last_name', descending: true)->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 3,
                                'sort' => 'last_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an ascending order', function () {
                    it('should list the last page of up to 25 customers sorted by first name in ascending order', function () {
                        $page = collect($this->searchResults)->sortBy('first_name')->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 3,
                                'sort' => 'first_name_asc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });

                describe('And a sort parameter requesting to sort by first name in an descending order', function () {
                    it('should list the last page of up to 25 customers sorted by first name in descending order', function () {
                        $page = collect($this->searchResults)->sortBy('first_name', descending: true)->skip(50)->take(25)->values()->toArray();
                        $this
                            ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                            ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                                'merchant' => $this->merchant['id'],
                                'search' => $this->searchTerm,
                                'page' => 3,
                                'sort' => 'first_name_desc',
                            ]))
                            ->assertOk()
                            ->assertJson(['data' => $page]);
                    });
                });
            });

            describe('And a non-existent page number is specified', function () {
                it('should return an empty data set', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                            'merchant' => $this->merchant['id'],
                            'search' => $this->searchTerm,
                            'page' => 100,
                        ]))
                        ->assertOk()
                        ->assertJson(['data' => []]);
                });
            });
        });
    });

    describe('When a request is made to list the customers for a non-existent merchant with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_CUSTOMERS, ['merchant' => 999999]))
                ->assertNotFound()
                ->assertJson([
                    'message' => 'No query results for model [Merchant] 999999',
                ]);
        });
    });

    describe('When a request is made to list a customer for an invalid merchant id with a valid GlobalSuperAdmin API Token', function () {
        it('should respond with HTTP Not Found', function () {
            $invalidMerchantId = ' '.$this->merchant['id'].' ';

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_CUSTOMERS, [
                    'merchant' => $invalidMerchantId,
                ]))
                ->assertNotFound();
        });
    });

    describe('When a request is made to list customers with an invalid API Token', function () {
        it('should respond with HTTP Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to list customers with an invalid Authorization header', function () {
        it('should respond with HTTP Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::CREATE_CUSTOMER, ['merchant' => $this->merchant['id']]))
                ->assertUnauthorized()
                ->assertJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
