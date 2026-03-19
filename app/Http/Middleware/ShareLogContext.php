<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware that shares request and authentication context
 * with the logger for the duration of the request lifecycle.
 *
 * Adds structured metadata such as HTTP details, request ID,
 * authenticated user information, and merchant context so that
 * all log entries are consistent and easier to trace.
 *
 * The request ID is taken from the `X-Request-Id` header when present;
 * otherwise, a new ULID is generated.
 */
class ShareLogContext
{
    /**
     * Attach shared logging context for the current request.
     *
     * Collects HTTP and authentication-related metadata and
     * shares it with the logger so that all logs generated
     * during this request include consistent context.
     *
     * This includes route information, request details,
     * a unique request ID, and authenticated user data.
     *
     * @param  \Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? Auth::guard('sanctum')->user();

        Log::shareContext([
            'http' => [
                'route_name' => optional($request->route())->getName(),
                'http_method' => $request->method(),
                'path' => $request->path(),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'request_id' => $request->header('X-Request-Id') ?? (string) Str::ulid(),
            ],
            'auth' => [
                'user_id' => $user?->id,
                'role' => $user?->role,
            ],
        ]);

        return $next($request);
    }
}
