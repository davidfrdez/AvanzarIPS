<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Contracts\PacienteServiceInterface;
use App\Services\PacienteService;
use App\Support\Parametros;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        PacienteServiceInterface::class => PacienteService::class,
    ];

    public function register(): void
    {
    }

    public function boot(): void
    {
        // Cierre por inactividad y cuenta desactivada: el callback corre ANTES de que Sanctum
        // actualice last_used_at, asi que compara contra el uso anterior del token.
        Sanctum::authenticateAccessTokensUsing(function ($accessToken, bool $valido): bool {
            if (! $valido) {
                return false;
            }

            $ultimoUso = $accessToken->last_used_at ?? $accessToken->created_at;
            if ($ultimoUso->lt(now()->subMinutes(Parametros::int('seguridad.inactividad_minutos')))) {
                return false;
            }

            $usuario = $accessToken->tokenable;

            return (bool) $usuario?->esta_activo && ! $usuario->accesoVencido();
        });

        // Limite general de la API (por usuario autenticado o por IP).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        // Limite estricto para operaciones costosas (PDF, importaciones, exportaciones).
        RateLimiter::for('pesado', fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
    }
}
