<?php

use App\Http\Middleware\EnforceSessionPolicy;
use App\Http\Middleware\EnsureRecentAuthentication;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->append(SecurityHeaders::class);
        // Politique de session puis contrôle de rôle précèdent la résolution des modèles : un compte inactif reçoit 401
        // et un compétiteur 403 sur une route de gestion, que la ressource existe ou non (pas d'oracle d'existence).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnforceSessionPolicy::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureRole::class);
        $middleware->alias([
            'reauth' => EnsureRecentAuthentication::class,
            'role' => EnsureRole::class,
            'session.policy' => EnforceSessionPolicy::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
