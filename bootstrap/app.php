<?php

use App\Http\Middleware\ShareLogContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware
            // API-only app: return 401 instead of redirecting to login route
            ->redirectGuestsTo(fn () => null)
            ->alias([
                'abilities' => CheckAbilities::class,
                'ability' => CheckForAnyAbility::class,
                'log.context' => ShareLogContext::class,
            ])
            ->trustProxies(
                at: '*',
                headers: Request::HEADER_X_FORWARDED_PROTO
            )
            ->prependToGroup('api', ShareLogContext::class)
            // Swap the ordering of middleware so that auth checks are done
            // before route model binding, i.e. we want sanctum to check abilities
            // before we try to resolve a model from the route.
            ->priority([
                \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
                \Illuminate\Cookie\Middleware\EncryptCookies::class,
                \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
                \Illuminate\Session\Middleware\StartSession::class,
                \Illuminate\View\Middleware\ShareErrorsFromSession::class,
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
                \Illuminate\Routing\Middleware\ThrottleRequests::class,
                \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
                \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
                \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
                \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
                \Illuminate\Routing\Middleware\SubstituteBindings::class,
                \Illuminate\Auth\Middleware\Authorize::class,
            ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API-only app: always return JSON responses for exceptions
        $exceptions->shouldRenderJsonWhen(fn () => true);

        $exceptions->renderable(function (NotFoundHttpException $e, $request) {
            $previous = $e->getPrevious();

            if ($previous instanceof ModelNotFoundException) {
                return response()->json([
                    'message' => 'No query results for model ['.class_basename($previous->getModel()).'] '.implode(', ', $previous->getIds()),
                ], Response::HTTP_NOT_FOUND);
            }

            return null;
        });

    })->create();
