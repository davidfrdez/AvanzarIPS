<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CitaConsulta;
use App\Models\ControlConsulta;
use App\Models\Paciente;
use App\Models\User;
use App\Services\ConsultaExternaService;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Citas de consulta externa, consulta y controles (4c.1–4c.2). Permiso por ruta + alcance por sede. El especialista
 * (quien ordena programa y no gestiona citas) solo ve y atiende sus propias citas; las ajenas responden 404.
 */
class CitaConsultaController extends Controller
{
    public function __construct(private readonly ConsultaExternaService $servicio)
    {
    }

    public static function esEspecialista(User $usuario): bool
    {
        return $usuario->tienePermiso(ConsultaExternaService::PERMISO_ESPECIALISTA) && ! $usuario->tienePermiso('citas_consulta.gestionar');
    }

    public function especialistas(Request $request): JsonResponse
    {
        $datos = $request->validate(['sede_id' => ['required', 'integer']]);
        abort_unless(AlcancePacientes::puedeUsarSede($request->user(), (int) $datos['sede_id']), 404);

        return response()->json(['data' => $this->servicio->especialistasDeSede((int) $datos['sede_id'])]);
    }

    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'desde' => ['sometimes', 'date_format:Y-m-d'], 'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'especialista_id' => ['sometimes', 'integer'], 'estado' => ['sometimes', Rule::in([...CitaConsulta::VIGENTES, ...CitaConsulta::FINALES])],
            'paciente_id' => ['sometimes', 'integer'],
        ]);
        $desde = $datos['desde'] ?? now()->toDateString();
        $hasta = $datos['hasta'] ?? $desde;
        abort_if(now()->parse($desde)->diffInDays(now()->parse($hasta)) > 62, 422, 'El rango maximo es de 62 dias.');

        $consulta = $this->alcance(CitaConsulta::query(), $request->user())
            ->whereDate('fecha', '>=', $desde)->whereDate('fecha', '<=', $hasta)
            ->when(isset($datos['especialista_id']), fn ($q) => $q->where('especialista_id', $datos['especialista_id']))
            ->when(isset($datos['estado']), fn ($q) => $q->where('estado', $datos['estado']))
            ->when(isset($datos['paciente_id']), fn ($q) => $q->where('paciente_id', $datos['paciente_id']));

        return response()->json(['data' => $this->lista($consulta)]);
    }

    public function delPaciente(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $consulta = $this->alcance(CitaConsulta::where('paciente_id', $paciente->id), $request->user());

        return response()->json(['data' => $this->lista($consulta, true)]);
    }

    public function store(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate([
            'especialista_id' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d'],
            'hora_inicio' => ['required', 'date_format:H:i'], 'motivo' => ['sometimes', 'nullable', 'string', 'max:500'],
            'control_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        return response()->json(['data' => $this->presentar($this->servicio->programar($paciente, $request->user(), $datos))], 201);
    }

    public function confirmar(Request $request, CitaConsulta $cita): JsonResponse
    {
        $this->exigir($request, $cita);

        return response()->json(['data' => $this->presentar($this->servicio->confirmar($cita))]);
    }

    public function cancelar(Request $request, CitaConsulta $cita): JsonResponse
    {
        $this->exigir($request, $cita);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']]);

        return response()->json(['data' => $this->presentar($this->servicio->cancelar($cita, $datos['motivo']))]);
    }

    public function noAsistio(Request $request, CitaConsulta $cita): JsonResponse
    {
        $this->exigir($request, $cita);
        $datos = $request->validate(['motivo' => ['sometimes', 'nullable', 'string', 'max:1000']]);

        return response()->json(['data' => $this->presentar($this->servicio->noAsistio($cita, $datos['motivo'] ?? null))]);
    }

    public function reprogramar(Request $request, CitaConsulta $cita): JsonResponse
    {
        $this->exigir($request, $cita);
        $datos = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'], 'hora_inicio' => ['required', 'date_format:H:i'],
            'motivo' => ['required', 'string', 'min:3', 'max:1000'], 'especialista_id' => ['sometimes', 'integer'],
        ]);
        [$original, $nueva] = $this->servicio->reprogramar(
            $cita, $request->user(), $datos['fecha'], $datos['hora_inicio'], $datos['motivo'],
            isset($datos['especialista_id']) ? (int) $datos['especialista_id'] : null,
        );

        return response()->json(['data' => ['original' => $this->presentar($original), 'nueva' => $this->presentar($nueva)]], 201);
    }

    /** Abre el borrador de la consulta en la HC; despues se edita y firma con las rutas de hc-documentos. */
    public function iniciarConsulta(Request $request, CitaConsulta $cita): JsonResponse
    {
        $this->exigir($request, $cita);
        $documento = $this->servicio->iniciarConsulta($cita, $request->user());

        return response()->json(['data' => ['cita' => $this->presentar($cita->refresh()), 'hc_documento_id' => $documento->id]], 201);
    }

    public function sugerirControl(Request $request, CitaConsulta $cita): JsonResponse
    {
        $this->exigir($request, $cita);
        $datos = $request->validate([
            'fecha_sugerida' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'nota' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $control = $this->servicio->sugerirControl($cita, $request->user(), $datos['fecha_sugerida'] ?? null, $datos['nota'] ?? null);

        return response()->json(['data' => $control], 201);
    }

    public function controles(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'estado' => ['sometimes', Rule::in([ControlConsulta::PENDIENTE, ControlConsulta::AGENDADO, ControlConsulta::DESCARTADO])],
            'hasta' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        $usuario = $request->user();

        $lista = AlcancePacientes::filtrarPorPaciente(ControlConsulta::query(), $usuario)
            ->when(self::esEspecialista($usuario), fn ($q) => $q->where('especialista_id', $usuario->id))
            ->where('estado', $datos['estado'] ?? ControlConsulta::PENDIENTE)
            ->when(isset($datos['hasta']), fn ($q) => $q->whereDate('fecha_sugerida', '<=', $datos['hasta']))
            ->with(['paciente:id,nombres,apellidos,tipo_documento,cedula', 'especialista:id,nombre'])
            ->orderBy('fecha_sugerida')->limit(500)->get()
            ->map(fn (ControlConsulta $c) => [
                'id' => $c->id, 'paciente_id' => $c->paciente_id, 'fecha_sugerida' => $c->fecha_sugerida->toDateString(),
                'vencido' => $c->estado === ControlConsulta::PENDIENTE && $c->fecha_sugerida->lt(today()),
                'nota' => $c->nota, 'estado' => $c->estado, 'cita_origen_id' => $c->cita_origen_id, 'cita_agendada_id' => $c->cita_agendada_id,
                'paciente' => $this->paciente($c->paciente), 'especialista' => $c->especialista?->only(['id', 'nombre']),
            ]);

        return response()->json(['data' => $lista]);
    }

    public function descartarControl(Request $request, ControlConsulta $control): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $control->paciente_id);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']]);

        return response()->json(['data' => $this->servicio->descartarControl($control, $datos['motivo'])]);
    }

    private function alcance($consulta, User $usuario)
    {
        return AlcancePacientes::filtrarPorPaciente($consulta, $usuario)
            ->when(self::esEspecialista($usuario), fn ($q) => $q->where('especialista_id', $usuario->id));
    }

    private function exigir(Request $request, CitaConsulta $cita): void
    {
        $usuario = $request->user();
        AlcancePacientes::exigir($usuario, $cita->paciente_id);
        abort_if(self::esEspecialista($usuario) && $cita->especialista_id !== $usuario->id, 404, 'Cita no encontrada.');
    }

    private function lista($consulta, bool $recientesPrimero = false)
    {
        return $consulta->with([
            'paciente:id,nombres,apellidos,tipo_documento,cedula', 'especialista:id,nombre', 'especialidad:id,nombre',
            'documento:id,estado', 'control:id,cita_origen_id,fecha_sugerida,estado',
        ])
            ->orderBy('fecha', $recientesPrimero ? 'desc' : 'asc')->orderBy('hora_inicio')->limit(500)->get()
            ->map(fn (CitaConsulta $c) => $this->presentar($c));
    }

    /** @return array<string, mixed> */
    private function presentar(CitaConsulta $c): array
    {
        $c->loadMissing(['paciente:id,nombres,apellidos,tipo_documento,cedula', 'especialista:id,nombre', 'especialidad:id,nombre', 'documento:id,estado', 'control']);

        return [
            'id' => $c->id, 'paciente_id' => $c->paciente_id, 'episodio_id' => $c->episodio_id, 'sede_id' => $c->sede_id,
            'fecha' => $c->fecha->toDateString(), 'hora_inicio' => $c->hora_inicio, 'hora_fin' => $c->hora_fin,
            'estado' => $c->estado, 'motivo' => $c->motivo, 'motivo_estado' => $c->motivo_estado,
            'confirmada_at' => $c->confirmada_at?->toIso8601String(), 'reprogramada_de_id' => $c->reprogramada_de_id,
            'paciente' => $this->paciente($c->paciente), 'especialista' => $c->especialista?->only(['id', 'nombre']),
            'especialidad' => $c->especialidad?->only(['id', 'nombre']),
            'consulta' => $c->documento ? ['hc_documento_id' => $c->documento->id, 'estado' => $c->documento->estado] : null,
            'control' => $c->control ? ['id' => $c->control->id, 'fecha_sugerida' => $c->control->fecha_sugerida->toDateString(), 'estado' => $c->control->estado] : null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function paciente(?Paciente $p): ?array
    {
        return $p ? ['id' => $p->id, 'nombre' => trim($p->nombres.' '.$p->apellidos), 'documento' => trim($p->tipo_documento.' '.$p->cedula)] : null;
    }
}
