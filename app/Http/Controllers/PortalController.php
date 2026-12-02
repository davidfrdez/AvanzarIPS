<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Models\Adjunto;
use App\Models\CitaConsulta;
use App\Models\ConsentimientoFirmado;
use App\Models\PortalAcceso;
use App\Models\Pqrs;
use App\Models\Sede;
use App\Models\Sesion;
use App\Models\User;
use App\Services\PortalService;
use App\Services\PqrsService;
use App\Support\Auditoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal de pacientes y responsables (Etapa 5, decision 69). Solo lectura de lo que el acceso vigente permite
 * (proximas citas sin motivo clinico y consentimientos firmados por la misma persona) y radicacion de PQRS.
 * Cada lectura se audita. Un paciente sin acceso vigente se responde 404 para no revelar que existe.
 */
class PortalController extends Controller
{
    public function __construct(private readonly PortalService $portal, private readonly PqrsService $pqrs)
    {
    }

    /** Publico (con limite de intentos): activa la cuenta con el codigo del correo y fija la clave. */
    public function activar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'correo' => ['required', 'email'], 'codigo' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        if (! $this->portal->activar($datos['correo'], $datos['codigo'], $datos['password'])) {
            return response()->json(['status' => 'error', 'message' => 'El código es incorrecto o ha expirado.'], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'Cuenta activada. Ya puedes ingresar con tu correo y tu contraseña.']);
    }

    public function pacientes(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $lista = PortalAcceso::vigentes()->where('usuario_id', $usuario->id)
            ->with(['paciente:id,nombres,apellidos,tipo_documento,cedula', 'responsable:id,parentesco'])
            ->orderBy('id')->get()
            ->map(fn (PortalAcceso $a) => [
                'acceso_id' => $a->id,
                'paciente' => [
                    'id' => $a->paciente->id, 'nombres' => $a->paciente->nombres, 'apellidos' => $a->paciente->apellidos,
                    'tipo_documento' => $a->paciente->tipo_documento, 'documento' => self::enmascarar((string) $a->paciente->cedula),
                ],
                'relacion' => $a->responsable_id ? ($a->responsable?->parentesco ?? 'Responsable') : 'Titular',
            ]);
        Auditoria::registrar(AccionAuditoria::CONSULTAR, 'portal_pacientes', 0, ['total' => $lista->count()]);

        return response()->json(['data' => $lista]);
    }

    public function citas(Request $request, int $paciente): JsonResponse
    {
        $this->acceso($request->user(), $paciente);
        $hoy = now()->toDateString();
        $sedes = Sede::pluck('nombre', 'id');

        $sesiones = Sesion::where('paciente_id', $paciente)->where('estado', Sesion::PROGRAMADA)->whereDate('fecha', '>=', $hoy)
            ->orderBy('fecha')->orderBy('hora_inicio')->limit(100)->get()
            ->map(fn (Sesion $s) => [
                'tipo' => 'rehabilitacion', 'id' => $s->id, 'fecha' => $s->fecha?->toDateString(), 'hora_inicio' => $s->hora_inicio,
                'hora_fin' => $s->hora_fin, 'estado' => $s->estado, 'sede' => $sedes[$s->sede_id] ?? null,
            ]);
        $consultas = CitaConsulta::where('paciente_id', $paciente)->whereIn('estado', CitaConsulta::ABIERTAS)->whereDate('fecha', '>=', $hoy)
            ->with(['especialidad:id,nombre', 'especialista:id,nombre'])->orderBy('fecha')->orderBy('hora_inicio')->limit(100)->get()
            ->map(fn (CitaConsulta $c) => [
                'tipo' => 'consulta', 'id' => $c->id, 'fecha' => $c->fecha?->toDateString(), 'hora_inicio' => $c->hora_inicio,
                'hora_fin' => $c->hora_fin, 'estado' => $c->estado, 'sede' => $sedes[$c->sede_id] ?? null,
                'especialidad' => $c->especialidad?->nombre, 'profesional' => $c->especialista?->nombre,
            ]);

        $todas = $sesiones->concat($consultas)->sortBy(fn ($c) => $c['fecha'].' '.$c['hora_inicio'])->values();
        Auditoria::registrar(AccionAuditoria::CONSULTAR, 'portal_citas', 0, ['total' => $todas->count()], $paciente);

        return response()->json(['data' => $todas]);
    }

    public function consentimientos(Request $request, int $paciente): JsonResponse
    {
        $acceso = $this->acceso($request->user(), $paciente);
        $lista = $this->consentimientosDe($acceso)->with('version.plantilla:id,nombre')->orderByDesc('registrado_at')->get()
            ->map(fn (ConsentimientoFirmado $c) => [
                'id' => $c->id, 'documento' => $c->version?->plantilla?->nombre, 'version' => $c->version?->version,
                'estado' => $c->estado, 'registrado_at' => $c->registrado_at?->toIso8601String(),
                'revocado_at' => $c->revocado_at?->toIso8601String(), 'tiene_pdf' => $c->pdf_adjunto_id !== null,
            ]);
        Auditoria::registrar(AccionAuditoria::CONSULTAR, 'portal_consentimientos', 0, ['total' => $lista->count()], $paciente);

        return response()->json(['data' => $lista]);
    }

    public function consentimientoPdf(Request $request, int $paciente, int $consentimiento): StreamedResponse
    {
        $acceso = $this->acceso($request->user(), $paciente);
        $c = $this->consentimientosDe($acceso)->whereKey($consentimiento)->first() ?? abort(404, 'Documento no disponible.');
        $adjunto = Adjunto::find($c->pdf_adjunto_id) ?? abort(404, 'Documento no disponible.');
        $disco = Storage::disk($adjunto->disco);
        abort_unless($disco->exists($adjunto->ruta), 404, 'Documento no disponible.');
        Auditoria::registrar(AccionAuditoria::CONSULTAR, 'portal_consentimiento_pdf', $c->id, [], $paciente);

        return $disco->download($adjunto->ruta, $adjunto->nombre_original, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function radicarPqrs(Request $request, int $paciente): JsonResponse
    {
        $this->acceso($request->user(), $paciente);
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(Pqrs::TIPOS)], 'asunto' => ['required', 'string', 'min:5', 'max:200'],
            'descripcion' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        return response()->json(['data' => self::presentarPqrs($this->pqrs->radicar($request->user(), $paciente, $datos), false)], 201);
    }

    public function misPqrs(Request $request): JsonResponse
    {
        $lista = Pqrs::where('usuario_id', $request->user()->id)->with('paciente:id,nombres,apellidos')
            ->orderByDesc('created_at')->limit(200)->get()->map(fn (Pqrs $p) => self::presentarPqrs($p, false));
        Auditoria::registrar(AccionAuditoria::CONSULTAR, 'portal_pqrs', 0, ['total' => $lista->count()]);

        return response()->json(['data' => $lista]);
    }

    public function verPqrs(Request $request, Pqrs $pqrs): JsonResponse
    {
        abort_unless($pqrs->usuario_id === $request->user()->id, 404, 'PQRS no encontrada.');
        Auditoria::registrar(AccionAuditoria::CONSULTAR, 'portal_pqrs', $pqrs->id, [], $pqrs->paciente_id);

        return response()->json(['data' => self::presentarPqrs($pqrs->load('paciente:id,nombres,apellidos'), false)]);
    }

    /** Acceso vigente del usuario al paciente o 404. */
    private function acceso(User $usuario, int $pacienteId): PortalAcceso
    {
        return PortalAcceso::vigentes()->where('usuario_id', $usuario->id)->where('paciente_id', $pacienteId)->orderBy('id')->first()
            ?? abort(404, 'Paciente no encontrado.');
    }

    /** Consentimientos firmados (o luego revocados) por la misma persona del acceso, nunca los de otro firmante. */
    private function consentimientosDe(PortalAcceso $acceso): \Illuminate\Database\Eloquent\Builder
    {
        return ConsentimientoFirmado::where('paciente_id', $acceso->paciente_id)
            ->whereIn('estado', [ConsentimientoFirmado::FIRMADO, ConsentimientoFirmado::REVOCADO])
            ->when($acceso->responsable_id,
                fn ($q) => $q->where('firmante_tipo', ConsentimientoFirmado::FIRMANTE_RESPONSABLE)->where('responsable_id', $acceso->responsable_id),
                fn ($q) => $q->where('firmante_tipo', ConsentimientoFirmado::FIRMANTE_PACIENTE));
    }

    /** @return array<string, mixed> En el portal nunca va la nota interna de tramite ni quien la gestiono. */
    public static function presentarPqrs(Pqrs $p, bool $interno): array
    {
        $base = [
            'id' => $p->id, 'radicado' => $p->radicado, 'tipo' => $p->tipo, 'asunto' => $p->asunto, 'descripcion' => $p->descripcion,
            'estado' => $p->estado, 'vence_el' => $p->vence_el?->toDateString(), 'vencida' => $p->vencida(),
            'radicada_at' => $p->created_at?->toIso8601String(), 'respuesta' => $p->respuesta,
            'respondida_at' => $p->respondida_at?->toIso8601String(), 'cerrada_at' => $p->cerrada_at?->toIso8601String(),
            'paciente' => $p->relationLoaded('paciente') && $p->paciente
                ? ['id' => $p->paciente->id, 'nombres' => $p->paciente->nombres, 'apellidos' => $p->paciente->apellidos] : null,
        ];
        if ($interno) {
            $base += [
                'nota_tramite' => $p->nota_tramite, 'tramitada_at' => $p->tramitada_at?->toIso8601String(),
                'radicada_por' => $p->relationLoaded('usuario') ? $p->usuario?->nombre : null,
            ];
        }

        return $base;
    }

    private static function enmascarar(string $documento): string
    {
        $n = strlen($documento);

        return $n <= 4 ? $documento : str_repeat('•', $n - 4).substr($documento, -4);
    }
}
