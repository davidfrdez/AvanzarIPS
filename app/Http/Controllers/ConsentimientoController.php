<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\ConsentimientoFirmadoResource;
use App\Models\Adjunto;
use App\Models\ConsentimientoFirmado;
use App\Models\ConsentimientoPlantilla;
use App\Models\Episodio;
use App\Models\Paciente;
use App\Services\ConsentimientoService;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Consentimientos de un paciente (4a.5). Permiso + alcance por sede; lecturas y descargas auditadas. */
class ConsentimientoController extends Controller
{
    public function __construct(private readonly ConsentimientoService $servicio)
    {
    }

    /** Registros del paciente y, por plantilla aplicable, si hay uno firmado vigente (para la lista de pendientes). */
    public function index(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);

        $registros = ConsentimientoFirmado::where('paciente_id', $paciente->id)
            ->with(['version.plantilla:id,codigo,nombre', 'registradoPor:id,nombre'])
            ->orderByDesc('registrado_at')->orderByDesc('id')->get();

        $servicios = $paciente->episodios()->where('estado', '!=', Episodio::ESTADO_CERRADO)->pluck('servicio')->unique()->all();
        $plantillas = ConsentimientoPlantilla::where('activo', true)
            ->where(fn ($q) => $q->whereNull('servicio')->orWhereIn('servicio', $servicios))
            ->orderBy('nombre')->get()
            ->map(function (ConsentimientoPlantilla $p) use ($registros) {
                $vigente = $registros->first(fn (ConsentimientoFirmado $c) => $c->estado === ConsentimientoFirmado::FIRMADO && $c->version?->plantilla_id === $p->id);

                return [
                    'codigo' => $p->codigo, 'nombre' => $p->nombre, 'servicio' => $p->servicio,
                    'tiene_texto_publicado' => $p->versionVigente() !== null,
                    'firmado_vigente_id' => $vigente?->id,
                ];
            });

        return response()->json(['data' => [
            'plantillas' => $plantillas,
            'registros' => ConsentimientoFirmadoResource::collection($registros)->resolve($request),
        ]]);
    }

    public function store(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate([
            'plantilla' => ['required', 'string', 'max:40'],
            'episodio_id' => ['sometimes', 'nullable', 'integer'],
            'firmante_tipo' => ['required', Rule::in([ConsentimientoFirmado::FIRMANTE_PACIENTE, ConsentimientoFirmado::FIRMANTE_RESPONSABLE])],
            'responsable_id' => ['required_if:firmante_tipo,'.ConsentimientoFirmado::FIRMANTE_RESPONSABLE, 'nullable', 'integer'],
            'decision' => ['required', Rule::in(['firma', 'no_firma'])],
            'firma_png' => ['required_if:decision,firma', 'nullable', 'string', 'max:300000'],
            'observacion' => ['nullable', 'string', 'max:500'],
        ]);

        $c = $this->servicio->registrar($paciente, $request->user(), $datos);

        return (new ConsentimientoFirmadoResource($c->load(['version.plantilla:id,codigo,nombre', 'registradoPor:id,nombre'])))
            ->response()->setStatusCode(201);
    }

    public function revocar(Request $request, Paciente $paciente, ConsentimientoFirmado $consentimiento): ConsentimientoFirmadoResource
    {
        $this->delPaciente($request, $paciente, $consentimiento);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:500']]);

        $c = $this->servicio->revocar($consentimiento, $request->user(), $datos['motivo']);

        return new ConsentimientoFirmadoResource($c->load(['version.plantilla:id,codigo,nombre', 'registradoPor:id,nombre']));
    }

    public function pdf(Request $request, Paciente $paciente, ConsentimientoFirmado $consentimiento): StreamedResponse
    {
        $this->delPaciente($request, $paciente, $consentimiento);
        $adjunto = Adjunto::find($consentimiento->pdf_adjunto_id) ?? abort(404, 'Documento no disponible.');
        $disco = Storage::disk($adjunto->disco);
        abort_unless($disco->exists($adjunto->ruta), 404, 'Documento no disponible.');

        return $disco->download($adjunto->ruta, $adjunto->nombre_original, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function delPaciente(Request $request, Paciente $paciente, ConsentimientoFirmado $c): void
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        abort_unless($c->paciente_id === $paciente->id, 404);
    }
}
