<?php

use App\Http\Middleware\EnsureKeycloakAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__ . '/../routes/web.php', commands: __DIR__ . '/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $proxyIp = getenv('TRUSTED_PROXY_IP');

        if (filter_var($proxyIp, FILTER_VALIDATE_IP)) {
            $middleware->trustProxies(
                at: [$proxyIp],
                headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
            );
        }

        $middleware->alias([
            'profile.complete' => \App\Http\Middleware\CheckProfileComplete::class,
            'keycloak.access' => EnsureKeycloakAccess::class,
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function ( ) {
        // $exceptions->render(function (Throwable $e, Request $request) {
        //     if ($e instanceof HttpExceptionInterface) {
        //         $status = $e->getStatusCode();

        //         if (view()->exists("errors.$status")) {
        //             return response()->view("errors.$status", [], $status);
        //         }
        //     }

        //     return response()->view('errors.500', [], 500);
        // });
    })
    ->create();
