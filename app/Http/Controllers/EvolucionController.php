<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Evolucion;
use App\Models\EvolucionObjetivo;
use App\Models\Paciente;
use App\Models\Programa;
use App\Models\Sesion;
use App\Services\EvolucionService;
use App\Support\AlcanceClinico;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Evolucion por sesion (4b.6). Permiso + alcance clinico (decision 48) en cada ruta; lecturas auditadas con `audita:`.
 * Un borrador solo lo ve su autor.
 */
class EvolucionController extends Controller
{
    public function __construct(private readonly EvolucionService $servicio)
    {
    }

    public function index(Request $request, Paciente $paciente): JsonResponse
    {
        AlcanceClinico::exigir($request->user(), $paciente);
        $datos = $request->validate($this->rango() + ['area_id' => ['sometimes', 'integer']]);

        $lista = $this->consulta($request, $paciente, $datos)->with(['area:id,codigo,nombre', 'autor:id,nombre', 'sesion:id,fecha,hora_inicio,hora_fin'])
            ->withCount('objetivos')->orderByDesc('id')->limit(500)->get();

        return response()->json(['data' => $lista->map(fn (Evolucion $e) => $this->evolucion($e, false))]);
    }

    public function show(Request $request, Evolucion $evolucion): JsonResponse
    {
        $this->visible($request, $evolucion);

        return response()->json(['data' => $this->evolucion($evolucion, true)]);
    }

    public function store(Request $request, Sesion $sesion): JsonResponse
    {
        AlcanceClinico::exigir($request->user(), $sesion->paciente_id);
        $datos = $request->validate(['area_id' => ['required', 'integer'], 'tipo' => ['sometimes', Rule::in(Evolucion::TIPOS)]]);

        $evolucion = $this->servicio->crear($sesion, $request->user(), (int) $datos['area_id'], $datos['tipo'] ?? null);

        return response()->json(['data' => $this->evolucion($evolucion, true)], 201);
    }

    public function update(Request $request, Evolucion $evolucion): JsonResponse
    {
        $this->visible($request, $evolucion);
        $datos = $request->validate([
            'version' => ['required', 'integer'],
            'tipo' => ['sometimes', Rule::in(Evolucion::TIPOS)],
            'sin_novedad' => ['sometimes', 'boolean'],
            'observaciones' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'objetivos' => ['sometimes', 'array', 'max:20'],
            'objetivos.*.programa_objetivo_id' => ['required', 'integer'],
            'objetivos.*.apoyo' => ['sometimes', 'nullable', 'string', 'max:150'],
            'objetivos.*.actividad' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'objetivos.*.logro' => ['sometimes', 'nullable', Rule::in(Evolucion::LOGROS)],
        ]);

        return response()->json(['data' => $this->evolucion($this->servicio->guardar($evolucion, $request->user(), $datos), true)]);
    }

    public function firmar(Request $request, Evolucion $evolucion): JsonResponse
    {
        $this->visible($request, $evolucion);
        $datos = $request->validate(['password' => ['required', 'string']]);

        return response()->json(['data' => $this->evolucion($this->servicio->firmar($evolucion, $request->user(), $datos['password']), true)]);
    }

    public function anular(Request $request, Evolucion $evolucion): JsonResponse
    {
        $this->visible($request, $evolucion);
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:1000'],
            'password' => [$evolucion->estado === Evolucion::FIRMADA ? 'required' : 'sometimes', 'string'],
        ]);

        return response()->json(['data' => $this->evolucion($this->servicio->anular($evolucion, $request->user(), $datos['motivo'], $datos['password'] ?? null), true)]);
    }

    /** Hoja de evolucion F-GDG-020 (equivalente a F3 FORMULARIO) por paciente y rango de fechas. Solo firmadas. */
    public function pdf(Request $request, Paciente $paciente): Response
    {
        AlcanceClinico::exigir($request->user(), $paciente);
        $datos = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'area_id' => ['sometimes', 'integer'],
        ]);

        $evoluciones = $this->consulta($request, $paciente, $datos)->where('estado', Evolucion::FIRMADA)
            ->with(['area:id,nombre', 'sesion:id,fecha,hora_inicio,hora_fin', 'objetivos'])->get()
            ->sortBy(fn (Evolucion $e) => $e->sesion->fecha->toDateString().' '.$e->sesion->hora_inicio.' '.$e->id)->values();
        $paciente->load(['epsCatalogo:id,nombre', 'ingreso.cie10:id,codigo,descripcion']);
        $programa = Programa::where('paciente_id', $paciente->id)->where('estado', Programa::VIGENTE)->orderByDesc('id')->first();

        $pdf = Pdf::loadView('pdf.evolucion', [
            'paciente' => $paciente, 'evoluciones' => $evoluciones, 'programa' => $programa,
            'desde' => $datos['desde'], 'hasta' => $datos['hasta'],
        ]);

        return $pdf->download("evolucion_{$paciente->id}_{$datos['desde']}_{$datos['hasta']}.pdf");
    }

    /** @return array<string, list<string>> */
    private function rango(): array
    {
        return ['desde' => ['sometimes', 'date_format:Y-m-d'], 'hasta' => ['sometimes', 'date_format:Y-m-d']];
    }

    private function consulta(Request $request, Paciente $paciente, array $datos)
    {
        return Evolucion::where('paciente_id', $paciente->id)
            ->where(fn ($q) => $q->where('estado', '!=', Evolucion::BORRADOR)->orWhere('autor_id', $request->user()->id))
            ->when(isset($datos['area_id']), fn ($q) => $q->where('area_id', $datos['area_id']))
            ->when(isset($datos['desde']), fn ($q) => $q->whereHas('sesion', fn ($s) => $s->whereDate('fecha', '>=', $datos['desde'])))
            ->when(isset($datos['hasta']), fn ($q) => $q->whereHas('sesion', fn ($s) => $s->whereDate('fecha', '<=', $datos['hasta'])));
    }

    private function visible(Request $request, Evolucion $evolucion): void
    {
        AlcanceClinico::exigir($request->user(), $evolucion->paciente_id);
        abort_if($evolucion->estado === Evolucion::BORRADOR && $evolucion->autor_id !== $request->user()->id, 404);
    }

    /** @return array<string, mixed> */
    private function evolucion(Evolucion $e, bool $detalle): array
    {
        $e->loadMissing(['area:id,codigo,nombre', 'autor:id,nombre', 'sesion:id,fecha,hora_inicio,hora_fin']);
        $base = [
            'id' => $e->id, 'sesion_id' => $e->sesion_id, 'paciente_id' => $e->paciente_id, 'episodio_id' => $e->episodio_id,
            'programa_id' => $e->programa_id, 'numero_sesion' => $e->numero_sesion, 'tipo' => $e->tipo, 'estado' => $e->estado,
            'version' => $e->version,
            'area' => ['id' => $e->area->id, 'codigo' => $e->area->codigo, 'nombre' => $e->area->nombre],
            'autor' => ['id' => $e->autor->id, 'nombre' => $e->autor->nombre],
            'sesion' => ['fecha' => $e->sesion->fecha->toDateString(), 'hora_inicio' => $e->sesion->hora_inicio, 'hora_fin' => $e->sesion->hora_fin],
            'firmado_at' => optional($e->firmado_at)->toIso8601String(),
            'anulada_at' => optional($e->anulada_at)->toIso8601String(),
            'motivo_anulacion' => $e->motivo_anulacion,
        ];
        if (! $detalle) {
            return $base + ['objetivos_count' => (int) ($e->objetivos_count ?? 0)];
        }

        return $base + [
            'sin_novedad' => $e->sin_novedad,
            'observaciones' => $e->observaciones,
            'sello' => $e->sello,
            'integridad_valida' => $e->firma_hash ? $e->integridadValida() : null,
            'objetivos' => $e->objetivos()->get()->map(fn (EvolucionObjetivo $o) => $o->only([
                'id', 'programa_objetivo_id', 'objetivo_id', 'codigo', 'descripcion', 'apoyo', 'actividad', 'logro', 'orden',
            ]))->values(),
            'objetivos_disponibles' => $e->estado === Evolucion::BORRADOR ? $this->servicio->objetivosDisponibles($e) : null,
        ];
    }
}
