<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\AccionAuditoria;
use App\Support\Auditoria;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registra los ACCESOS DE LECTURA a datos clinicos o sensibles (Ley 2015): quien, cuando, que recurso
 * y, si aplica, de que paciente. Se registra solo si la respuesta fue exitosa.
 * No guarda valores de filtros ni datos personales: solo los nombres de los filtros usados.
 *
 * Uso: ->middleware('audita:historias-ingreso')
 */
class AuditaLectura
{
    public function handle(Request $request, Closure $next, string $recurso): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300 && $request->user()) {
            $registro = $request->route('paciente') ?? $request->route('id') ?? $request->route('user');
            $registroId = is_object($registro) ? (int) $registro->getKey() : (int) $registro;

            $pacienteId = $request->route('paciente') !== null || $request->route('id') !== null
                ? $registroId
                : ($request->query('paciente_id') !== null ? (int) $request->query('paciente_id') : null);

            Auditoria::registrar(
                AccionAuditoria::CONSULTAR,
                $recurso,
                $registroId,
                ['ruta' => $request->route()?->uri(), 'filtros' => array_keys($request->query())],
                $pacienteId ?: null,
            );
        }

        return $response;
    }
}
