<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditoriaCambio;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\Terapia;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dashboard minimo (M3): solo conteos reales, sin graficos ni datos personales.
 * Cada bloque aparece unicamente si el usuario tiene el permiso de ese modulo, asi que cualquier rol
 * autenticado puede consultar el endpoint y ve solo lo suyo. Los indicadores de negocio (cumplimiento,
 * 100/80/50 %) quedan para M7/M10 y dependen de N4.
 */
class DashboardController extends Controller
{
    public function metrics(Request $request): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $ahora = now();
        $bloques = [];

        if ($usuario->tienePermiso('usuarios.ver')) {
            $bloques['usuarios'] = [
                'activos' => User::where('esta_activo', true)->count(),
                'inactivos' => User::where('esta_activo', false)->count(),
                'bloqueados' => User::where('bloqueado_hasta', '>', $ahora)->count(),
                'con_cambio_de_clave_pendiente' => User::where('esta_activo', true)->where('debe_cambiar_clave', true)->count(),
            ];
        }

        if ($usuario->tienePermiso('pacientes.ver')) {
            $bloques['pacientes'] = [
                'registrados' => Paciente::count(),
                'nuevos_mes' => Paciente::where('created_at', '>=', $ahora->copy()->startOfMonth())->count(),
            ];
        }

        if ($usuario->tienePermiso('agenda.ver')) {
            $bloques['agenda'] = [
                'citas_hoy' => Cita::whereBetween('programada_para', [$ahora->copy()->startOfDay(), $ahora->copy()->endOfDay()])->count(),
                'citas_proximos_7_dias' => Cita::whereBetween('programada_para', [$ahora, $ahora->copy()->addDays(7)])->count(),
            ];
        }

        if ($usuario->tienePermiso('terapias.ver')) {
            $bloques['terapias'] = [
                'registradas_mes' => Terapia::where('fecha_hora', '>=', $ahora->copy()->startOfMonth())->count(),
            ];
        }

        if ($usuario->tienePermiso('auditoria.ver')) {
            $desde = $ahora->copy()->subDay();
            $bloques['seguridad'] = [
                'ingresos_fallidos_24h' => AuditoriaCambio::where('accion', 'INICIO_SESION_FALLIDO')->where('created_at', '>=', $desde)->count(),
                'bloqueos_24h' => AuditoriaCambio::where('accion', 'BLOQUEO_CUENTA')->where('created_at', '>=', $desde)->count(),
            ];
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'generado_at' => $ahora->toIso8601String(),
                'bloques' => (object) $bloques,
            ],
        ]);
    }
}
