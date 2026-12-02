<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\EpisodioResource;
use App\Http\Resources\IngresoDocumentoResource;
use App\Http\Resources\IngresoResource;
use App\Models\Adjunto;
use App\Models\DocumentoIngreso;
use App\Models\Episodio;
use App\Models\Ingreso;
use App\Models\IngresoDocumento;
use App\Models\Paciente;
use App\Services\IngresoService;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ingreso administrativo, checklist de documentos y episodios (4a.3). Todas las rutas cuelgan de un paciente
 * y aplican el alcance por sede. Admision no ve ni escribe campos clinicos aqui (PAC-06).
 */
class IngresoController extends Controller
{
    /** Tamano maximo por adjunto, en KB (valor tecnico por defecto, ajustable). */
    public const MAX_KB = 10240;

    public function __construct(private readonly IngresoService $servicio)
    {
    }

    public function show(Request $request, Paciente $paciente): IngresoResource
    {
        return new IngresoResource($this->servicio->cargar($this->ingresoDe($request, $paciente)));
    }

    public function store(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate($this->reglas(true));

        return (new IngresoResource($this->servicio->crear($paciente, $datos)))->response()->setStatusCode(201);
    }

    public function update(Request $request, Paciente $paciente): IngresoResource
    {
        $ingreso = $this->ingresoDe($request, $paciente);
        $reglas = $this->reglas(false);
        $reglas['servicio_destino'] = ['prohibited'];

        return new IngresoResource($this->servicio->actualizar($ingreso, $request->validate($reglas, [
            'servicio_destino.prohibited' => 'El destino inicial no se cambia; abra o cierre episodios para cambiar de servicio.',
        ])));
    }

    public function marcarDocumento(Request $request, Paciente $paciente, string $documento): IngresoDocumentoResource
    {
        $ingreso = $this->ingresoDe($request, $paciente);
        $datos = $request->validate([
            'estado' => ['required', Rule::in(IngresoDocumento::ESTADOS)],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        return new IngresoDocumentoResource($this->servicio->marcarDocumento($ingreso, $this->documento($documento), $datos));
    }

    public function adjuntar(Request $request, Paciente $paciente, string $documento): IngresoDocumentoResource
    {
        $ingreso = $this->ingresoDe($request, $paciente);
        $request->validate([
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAX_KB],
        ], [
            'archivo.mimes' => 'Solo se aceptan archivos PDF, JPG o PNG.',
            'archivo.max' => 'El archivo supera el tamano maximo permitido.',
        ]);

        return new IngresoDocumentoResource($this->servicio->adjuntar($ingreso, $this->documento($documento), $request->file('archivo')));
    }

    public function descargarAdjunto(Request $request, Paciente $paciente, Adjunto $adjunto): StreamedResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        abort_unless($adjunto->paciente_id === $paciente->id, 404);

        $disco = Storage::disk($adjunto->disco);
        abort_unless($disco->exists($adjunto->ruta), 404, 'Archivo no disponible.');

        return $disco->download($adjunto->ruta, $adjunto->nombre_original, [
            'Content-Type' => $adjunto->mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function episodios(Request $request, Paciente $paciente): AnonymousResourceCollection
    {
        AlcancePacientes::exigir($request->user(), $paciente);

        return EpisodioResource::collection($paciente->episodios()->orderByDesc('abierto_at')->orderByDesc('id')->get());
    }

    public function abrirEpisodio(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate([
            'servicio' => ['required', Rule::in(Episodio::SERVICIOS)],
            'origen_episodio_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $episodio = $this->servicio->abrirEpisodio($paciente, $datos['servicio'], $datos['origen_episodio_id'] ?? null);

        return (new EpisodioResource($episodio))->response()->setStatusCode(201);
    }

    public function cambiarEstadoEpisodio(Request $request, Paciente $paciente, Episodio $episodio): EpisodioResource
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        abort_unless($episodio->paciente_id === $paciente->id, 404);

        $datos = $request->validate([
            'estado' => ['required', Rule::in(Episodio::ESTADOS)],
            'motivo_cierre' => ['required_if:estado,'.Episodio::ESTADO_CERRADO, 'nullable', 'string', 'max:500'],
        ]);

        return new EpisodioResource($this->servicio->cambiarEstado($episodio, $datos['estado'], $datos['motivo_cierre'] ?? null));
    }

    /** @return array<string, mixed> */
    private function reglas(bool $creando): array
    {
        $opc = 'sometimes';

        return [
            'servicio_destino' => [$creando ? 'required' : $opc, Rule::in(Ingreso::DESTINOS)],
            'fecha_ingreso' => [$opc, 'date', 'before_or_equal:now'],
            'motivo_consulta' => [$opc, 'nullable', 'string', 'max:2000'],
            'cie10_id' => [$opc, 'nullable', 'integer', Rule::exists('cie10', 'id')->where('activo', 1)],
            'diagnostico_orden' => [$opc, 'nullable', 'string', 'max:500'],
            'horas_ordenadas' => [$opc, 'nullable', 'integer', 'min:0', 'max:999'],
            'fecha_orden_medica' => [$opc, 'nullable', 'date', 'before_or_equal:today'],
            'ips_ordenadora' => [$opc, 'nullable', 'string', 'max:150'],
            'usa_ruta' => [$opc, 'boolean'],
            'jornada' => [$opc, 'nullable', Rule::in(Ingreso::JORNADAS)],
            'dias' => [$opc, 'nullable', 'array'],
            'dias.*' => ['distinct', Rule::in(Ingreso::DIAS)],
        ];
    }

    private function ingresoDe(Request $request, Paciente $paciente): Ingreso
    {
        AlcancePacientes::exigir($request->user(), $paciente);

        return Ingreso::where('paciente_id', $paciente->id)->first() ?? abort(404, 'El paciente no tiene ingreso.');
    }

    private function documento(string $codigo): DocumentoIngreso
    {
        return DocumentoIngreso::where('codigo', $codigo)->first() ?? abort(404, 'Documento del checklist no encontrado.');
    }
}
