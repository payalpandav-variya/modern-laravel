<?php

use App\Enums\ApiRoutes;
use App\Models\Merchant;
use Illuminate\Support\Str;

describe('GET /api/v1/merchants', function () {
    beforeEach(function () {
        setupGlobalSuperAdmin();
        setupMerchantAdmin();
        $this->merchantResponses = Merchant::latest()->get()->toArray();

        // Clear the authentication guards to ensure each test is isolated
        // after making authenticated requests in setup.
        $this->app['auth']->forgetGuards();
    });

    describe('When a request is made list the merchants with a valid GlobalSuperAdmin API Token', function () {
        it('should list the first page of 25 merchants sorted by id in descending order', function () {
            $page = collect($this->merchantResponses)->take(25)->values()->toArray();

            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_MERCHANTS))
                ->assertOk()
                ->assertJson(['data' => $page]);
        });

        describe('And a page query string explicitly specifying', function () {
            describe('the first page', function () {
                it('should list the first page of 25 merchants sorted by id in descending order', function () {
                    $page = collect($this->merchantResponses)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_MERCHANTS, ['page' => 1]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('second page', function () {
                it('should list the second page of 25 merchants sorted by id in descending order', function () {
                    $page = collect($this->merchantResponses)->skip(25)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_MERCHANTS, ['page' => 2]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('the last page', function () {
                it('should list the last page of up to 25 merchants sorted by id in descending order', function () {
                    $page = collect($this->merchantResponses)->skip(75)->take(25)->values()->toArray();
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_MERCHANTS, ['page' => 4]))
                        ->assertOk()
                        ->assertJson(['data' => $page]);
                });
            });

            describe('a non-existent page number', function () {
                it('should return an empty data set', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_MERCHANTS, ['page' => 100]))
                        ->assertOk()
                        ->assertJson(['data' => []]);
                });
            });

            describe('not integer page number', function () {
                it('should respond with HTTP 422 and a validation error ', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_MERCHANTS, ['page' => fake()->word]))
                        ->assertUnprocessable()
                        ->assertJson(['message' => 'The page field must be an integer.']);
                });
            });

            describe('less than 1 page number', function () {
                it('should respond with HTTP 422 and a validation error ', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_MERCHANTS, ['page' => 0]))
                        ->assertUnprocessable()
                        ->assertJson(['message' => 'The page field must be at least 1.']);
                });
            });

            describe('blank page number', function () {
                it('should respond with HTTP 422 and a validation error ', function () {
                    $this
                        ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                        ->getJson(route(ApiRoutes::LIST_MERCHANTS, ['page' => '']))
                        ->assertUnprocessable()
                        ->assertJson(['message' => 'The page field must be an integer. (and 1 more error)']);
                });
            });
        });
    });

    describe('When a request is made to fetch all the merchants without an API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withoutHeader('Authorization')
                ->getJson(route(ApiRoutes::LIST_MERCHANTS))
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to fetch all the merchants with an invalid API Token', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $nonExistentToken = Str::random(40);

            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::LIST_MERCHANTS))
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made to fetch all the merchants with an invalid Authorization header', function () {
        it('should respond with HTTP 401 Unauthorized', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->globalSuperAdmin->api_key}")
                ->getJson(route(ApiRoutes::LIST_MERCHANTS))
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
