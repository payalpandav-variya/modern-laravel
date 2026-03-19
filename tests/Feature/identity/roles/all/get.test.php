<?php

use App\Enums\ApiRoutes;
use App\Models\User;
use Illuminate\Support\Str;

describe('GET /api/v1/user', function () {
    beforeEach(function () {
        $this->user = User::factory()->withApiKey()->create();
    });

    describe('When a request is made with a valid existing API Token', function () {
        it('should respond with HTTP OK and the user', function () {
            $this
                ->withHeader('Authorization', "Bearer {$this->user->api_key}")
                ->getJson(route(ApiRoutes::USER))
                ->assertOk()
                ->assertExactJson([
                    'data' => [
                        'id' => $this->user->id,
                        'role' => $this->user->role,
                        'created_at' => $this->user->created_at->format('Y-m-d\TH:i:s.u\Z'),
                        'updated_at' => $this->user->updated_at->format('Y-m-d\TH:i:s.u\Z'),
                    ],
                ]);
        });
    });

    describe('When a request is made without an API Token', function () {
        it('should respond with HTTP UNAUTHORIZED and the user', function () {
            $this
                ->getJson(route(ApiRoutes::USER))
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made with an invalid API Token', function () {
        it('should respond with HTTP UNAUTHORIZED and the user', function () {
            $nonExistentToken = Str::random(40);
            $this
                ->withHeader('Authorization', "Bearer {$nonExistentToken}")
                ->getJson(route(ApiRoutes::USER))
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });

    describe('When a request is made with an invalid Authorization header', function () {
        it('should respond with HTTP UNAUTHORIZED and the user', function () {
            $this
                ->withHeader('Authorization', "Basic {$this->user->api_key}")
                ->getJson(route(ApiRoutes::USER))
                ->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Unauthenticated.',
                ]);
        });
    });
});
