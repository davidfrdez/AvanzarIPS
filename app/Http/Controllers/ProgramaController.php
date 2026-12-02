<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\EscalaAplicada;
use App\Models\Paciente;
use App\Models\Programa;
use App\Models\ProgramaObjetivo;
use App\Services\ProgramaService;
use App\Support\AlcanceClinico;
use App\Support\AlcancePacientes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Programa de rehabilitacion por paciente (4b.3). Permiso + alcance por sede en todas las rutas; las lecturas
 * se auditan con `audita:`. Un borrador solo lo ve su autor; los demas ven las versiones firmadas.
 */
class ProgramaController extends Controller
{
    public function __construct(private readonly ProgramaService $servicio)
    {
    }

    public function index(Request $request, Paciente $paciente): JsonResponse
    {
        AlcanceClinico::exigir($request->user(), $paciente);

        $programas = Programa::where('paciente_id', $paciente->id)
            ->where(fn ($q) => $q->where('estado', '!=', Programa::BORRADOR)->orWhere('autor_id', $request->user()->id))
            ->with(['autor:id,nombre'])->withCount('objetivos')
            ->orderByDesc('episodio_id')->orderByDesc('version')->get();

        return response()->json(['data' => $programas->map(fn (Programa $p) => $this->programa($p, false))]);
    }

    public function show(Request $request, Paciente $paciente, Programa $programa): JsonResponse
    {
        return response()->json(['data' => $this->programa($this->visible($request, $paciente, $programa), true)]);
    }

    public function store(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        // Decision 48: el primer programa del paciente lo puede iniciar un profesional de la sede; las revisiones, quien lo tiene a cargo.
        if (AlcanceClinico::esProfesional($request->user()) && Programa::where('paciente_id', $paciente->id)->exists()) {
            AlcanceClinico::exigir($request->user(), $paciente);
        }
        $datos = $request->validate($this->reglas() + ['episodio_id' => ['required', 'integer']]);

        $programa = $this->servicio->crear($paciente, $request->user(), $datos);

        return response()->json(['data' => $this->programa($programa->refresh(), true)], 201);
    }

    public function update(Request $request, Paciente $paciente, Programa $programa): JsonResponse
    {
        $programa = $this->visible($request, $paciente, $programa);
        $datos = $request->validate($this->reglas());

        return response()->json(['data' => $this->programa($this->servicio->actualizar($programa, $request->user(), $datos), true)]);
    }

    public function firmar(Request $request, Paciente $paciente, Programa $programa): JsonResponse
    {
        $programa = $this->visible($request, $paciente, $programa);
        $datos = $request->validate(['password' => ['required', 'string']]);

        return response()->json(['data' => $this->programa($this->servicio->firmar($programa, $request->user(), $datos['password']), true)]);
    }

    /** Programa imprimible, equivalente a la hoja IMPRIMIR de F2. Solo versiones firmadas. */
    public function pdf(Request $request, Paciente $paciente, Programa $programa): Response
    {
        $programa = $this->visible($request, $paciente, $programa);
        abort_unless($programa->estaFirmado(), 404);

        $paciente->load(['sede:id,nombre', 'epsCatalogo:id,nombre', 'ingreso.cie10:id,codigo,descripcion']);
        $weefim = EscalaAplicada::where('paciente_id', $paciente->id)->where('tipo', EscalaAplicada::TIPO_WEEFIM)
            ->orderByDesc('fecha_aplicacion')->orderByDesc('id')->first();

        $pdf = Pdf::loadView('pdf.programa', [
            'programa' => $programa,
            'paciente' => $paciente,
            'weefim' => $weefim,
            'areas' => $programa->objetivos()->with('area:id,nombre,orden')->get()
                ->groupBy(fn (ProgramaObjetivo $o) => $o->area->nombre)
                ->sortBy(fn ($grupo) => $grupo->first()->area->orden),
            'integridad' => $programa->integridadValida(),
        ]);

        return $pdf->download("programa_{$programa->id}_v{$programa->version}.pdf");
    }

    /** @return array<string, list<mixed>> */
    private function reglas(): array
    {
        return [
            'modalidad_id' => ['sometimes', 'nullable', 'integer'],
            'canal_id' => ['sometimes', 'nullable', 'integer'],
            'nivel_funcionalidad_id' => ['sometimes', 'nullable', 'integer'],
            'observaciones' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'objetivos' => ['sometimes', 'array', 'max:100'],
            'objetivos.*' => ['integer'],
        ];
    }

    private function visible(Request $request, Paciente $paciente, Programa $programa): Programa
    {
        AlcanceClinico::exigir($request->user(), $paciente);
        abort_unless($programa->paciente_id === $paciente->id, 404);
        abort_if(! $programa->estaFirmado() && $programa->autor_id !== $request->user()->id, 404);

        return $programa;
    }

    /** @return array<string, mixed> */
    private function programa(Programa $p, bool $detalle): array
    {
        $p->loadMissing('autor:id,nombre');
        $base = [
            'id' => $p->id,
            'paciente_id' => $p->paciente_id,
            'episodio_id' => $p->episodio_id,
            'version' => $p->version,
            'programa_anterior_id' => $p->programa_anterior_id,
            'estado' => $p->estado,
            'autor' => $p->autor ? ['id' => $p->autor->id, 'nombre' => $p->autor->nombre] : null,
            'vigente_desde' => optional($p->vigente_desde)->toDateString(),
            'revisar_en' => optional($p->revisar_en)->toDateString(),
            'revision_vencida' => $p->estado === Programa::VIGENTE && $p->revisar_en !== null && $p->revisar_en->isPast(),
            'firmado_at' => optional($p->firmado_at)->toIso8601String(),
            'reemplazado_at' => optional($p->reemplazado_at)->toIso8601String(),
        ];
        if (! $detalle) {
            return $base + ['objetivos_count' => (int) ($p->objetivos_count ?? $p->objetivos()->count())];
        }

        $p->load(['objetivos.area:id,codigo,nombre']);

        return $base + [
            'modalidad_id' => $p->modalidad_id,
            'canal_id' => $p->canal_id,
            'nivel_funcionalidad_id' => $p->nivel_funcionalidad_id,
            'observaciones' => $p->observaciones,
            'resumen' => $p->resumen,
            'sello' => $p->sello,
            'integridad_valida' => $p->estaFirmado() ? $p->integridadValida() : null,
            'objetivos' => $p->objetivos->map(fn (ProgramaObjetivo $o) => [
                'id' => $o->id, 'objetivo_id' => $o->objetivo_id, 'codigo' => $o->codigo, 'descripcion' => $o->descripcion,
                'orden' => $o->orden, 'area' => ['id' => $o->area->id, 'codigo' => $o->area->codigo, 'nombre' => $o->area->nombre],
            ])->values(),
        ];
    }
}
