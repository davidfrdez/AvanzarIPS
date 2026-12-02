<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Limite general en toda la API (limitador 'api' definido en AppServiceProvider).
        $middleware->throttleApi('api');

        // Sesion del navegador por cookie HttpOnly (antes de auth:sanctum).
        $middleware->api(prepend: [\App\Http\Middleware\TokenDesdeCookie::class]);

        $middleware->alias([
            'clave.vigente' => \App\Http\Middleware\ForcePasswordChange::class,
            'audita' => \App\Http\Middleware\AuditaLectura::class,
            'permiso' => \App\Http\Middleware\RequierePermiso::class,
        ]);

        // Autorizar ANTES de resolver el modelo de la ruta: sin permiso se responde 403
        // (no 404), asi no se puede averiguar si un registro existe.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\ForcePasswordChange::class,
        );
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\RequierePermiso::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(function (Request $request, $e) {
            if ($request->is('api/*')) {
                return true;
            }

            return $request->expectsJson();
        });
    })->create();
