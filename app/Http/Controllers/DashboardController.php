<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditoriaCambio;
use App\Models\Cita;
use App\Models\CitaConsulta;
use App\Models\ControlConsulta;
use App\Models\Paciente;
use App\Models\Pqrs;
use App\Models\Sesion;
use App\Support\AlcancePacientes;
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

        // 4c.6: sesiones de rehabilitacion de hoy por estado y controles de consulta vencidos, dentro del alcance por sede.
        // Se atan a permisos operativos (no a dashboards.ver) para que el Superadmin siga sin cifras clinicas (decision 33).
        if ($usuario->tienePermiso('agenda.checkin') || $usuario->tienePermiso('agenda.asignar') || $usuario->tienePermiso('reportes.horas')) {
            $bloques['rehabilitacion_hoy'] = (object) AlcancePacientes::filtrarPorPaciente(Sesion::query(), $usuario)
                ->whereDate('fecha', $ahora->toDateString())->selectRaw('estado, count(*) as total')->groupBy('estado')
                ->pluck('total', 'estado')->map(fn ($n) => (int) $n)->all();
        }
        if ($usuario->tienePermiso('citas_consulta.ver') || $usuario->tienePermiso('citas_consulta.gestionar')) {
            $bloques['consulta_externa'] = [
                'citas_hoy' => AlcancePacientes::filtrarPorPaciente(CitaConsulta::query(), $usuario)->whereDate('fecha', $ahora->toDateString())
                    ->whereIn('estado', CitaConsulta::VIGENTES)->count(),
                'controles_vencidos' => AlcancePacientes::filtrarPorPaciente(ControlConsulta::query(), $usuario)
                    ->where('estado', ControlConsulta::PENDIENTE)->whereDate('fecha_sugerida', '<', $ahora->toDateString())->count(),
            ];
        }

        // Etapa 5: PQRS abiertas y vencidas dentro del alcance por sede (sin contenido de la PQRS).
        if ($usuario->tienePermiso('pqrs.gestionar')) {
            $base = fn () => AlcancePacientes::filtrarPorPaciente(Pqrs::query(), $usuario)->whereIn('estado', Pqrs::ABIERTAS);
            $bloques['pqrs'] = [
                'abiertas' => $base()->count(),
                'vencidas' => $base()->whereDate('vence_el', '<', $ahora->toDateString())->count(),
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
