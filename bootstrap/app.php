<?php

use App\Http\Middleware\DeprecatedRoute;
use App\Http\Middleware\RequireCurrentPassword;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api()->statefulApi();
        $middleware->api()->remove(ConvertEmptyStringsToNull::class);
        $middleware->append(StartSession::class);
        // There is no login page to redirect to; a guest on an API URL gets a 401 even without an Accept header
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias([
            'require.password' => RequireCurrentPassword::class,
            'deprecated.route' => DeprecatedRoute::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API errors are always JSON, never a redirect or an HTML page
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // v1: a missing or someone else's record is a plain 404 that doesn't name the model
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/v1/*')) {
                return response()->json(['message' => 'Not found.'], 404);
            }
        });
    })->create();
