<?php

use App\Http\Middleware\EnsureActiveApiActor;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsureOwnerApi;
use App\Http\Middleware\EnsureSuperAdminApi;
use App\Http\Middleware\EnsureWritableSubscription;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveApiBusiness;
use App\Http\Middleware\SetCurrentBusiness;
use App\Http\Middleware\SuperAdminMiddleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

// Prepend worktree autoloader for App and Database namespaces
spl_autoload_register(function ($class) {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__.'/../app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (file_exists($file)) {
            require_once $file;
        }
    } elseif (str_starts_with($class, 'Database\\Seeders\\')) {
        $file = __DIR__.'/../database/seeders/'.str_replace('\\', '/', substr($class, 17)).'.php';
        if (file_exists($file)) {
            require_once $file;
        }
    } elseif (str_starts_with($class, 'Database\\Factories\\')) {
        $file = __DIR__.'/../database/factories/'.str_replace('\\', '/', substr($class, 19)).'.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
}, prepend: true);

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '*'));

        $middleware->web(append: [
            SetCurrentBusiness::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
            'meta/data-deletion',
        ]);

        $middleware->alias([
            'super_admin' => SuperAdminMiddleware::class,
            'active_subscription' => EnsureActiveSubscription::class,
            'writable_subscription' => EnsureWritableSubscription::class,
            'api_active_actor' => EnsureActiveApiActor::class,
            'api_business' => ResolveApiBusiness::class,
            'api_super_admin' => EnsureSuperAdminApi::class,
            'api_owner' => EnsureOwnerApi::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Unauthenticated.',
                    'code' => 'UNAUTHENTICATED',
                ], 401);
            }

            return null;
        });
    })->create();
