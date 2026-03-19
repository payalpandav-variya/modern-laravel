<?php

use App\Enums\ApiRoutes;
use Symfony\Component\HttpFoundation\Response;

describe('GET /health', function () {
    it('should respond with a HTTP '.Response::HTTP_OK, function () {
        $this
            ->get(route(ApiRoutes::HEALTH))
            ->assertStatus(Response::HTTP_OK)
            ->assertExactJson([
                'status' => 'healthy',
            ]);
    });
});
