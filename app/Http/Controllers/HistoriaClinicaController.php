<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\HcDocumentoResource;
use App\Http\Resources\HcNotaAclaracionResource;
use App\Models\HcDocumento;
use App\Models\HistoriaClinica;
use App\Models\Paciente;
use App\Services\HistoriaClinicaService;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Historia clinica del paciente (4a.4). Todas las rutas aplican permiso + alcance por sede; las lecturas se
 * auditan con el middleware `audita:`. Un borrador solo lo ve su autor; los demas ven documentos firmados.
 */
class HistoriaClinicaController extends Controller
{
    public function __construct(private readonly HistoriaClinicaService $servicio)
    {
    }

    /** Indice de la HC: documentos sin contenido (el contenido se lee documento por documento). */
    public function show(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $hc = HistoriaClinica::where('paciente_id', $paciente->id)->first();

        $documentos = $hc ? $this->visibles($request, $hc->documentos()->getQuery())
            ->with(['formatoVersion.formato:id,codigo,nombre', 'autor:id,nombre', 'area:id,codigo,nombre'])
            ->withCount('aclaraciones')->orderByDesc('created_at')->orderByDesc('id')->get() : collect();

        return response()->json(['data' => [
            'paciente_id' => $paciente->id,
            'abierta_at' => optional($hc?->abierta_at)->toIso8601String(),
            'documentos' => $documentos->map(fn (HcDocumento $d) => (new HcDocumentoResource($d))->sinContenido()->toArray($request))->values(),
        ]]);
    }

    public function store(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate([
            'formato' => ['required', 'string', 'max:40'],
            'episodio_id' => ['sometimes', 'nullable', 'integer'],
            'area_id' => ['sometimes', 'nullable', 'integer'],
            'contenido' => ['present', 'array'],
        ]);

        $documento = $this->servicio->crearDocumento($paciente, $request->user(), $datos['formato'], $datos['episodio_id'] ?? null, $datos['contenido'], $datos['area_id'] ?? null);

        return (new HcDocumentoResource($this->cargar($documento)))->response()->setStatusCode(201);
    }

    public function documento(Request $request, Paciente $paciente, HcDocumento $documento): HcDocumentoResource
    {
        return new HcDocumentoResource($this->cargar($this->documentoVisible($request, $paciente, $documento)));
    }

    public function update(Request $request, Paciente $paciente, HcDocumento $documento): HcDocumentoResource
    {
        $documento = $this->documentoVisible($request, $paciente, $documento);
        $datos = $request->validate(['contenido' => ['present', 'array']]);

        return new HcDocumentoResource($this->cargar($this->servicio->actualizarBorrador($documento, $request->user(), $datos['contenido'])));
    }

    public function firmar(Request $request, Paciente $paciente, HcDocumento $documento): HcDocumentoResource
    {
        $documento = $this->documentoVisible($request, $paciente, $documento);
        $datos = $request->validate(['password' => ['required', 'string']]);

        return new HcDocumentoResource($this->cargar($this->servicio->firmar($documento, $request->user(), $datos['password'])));
    }

    public function aclarar(Request $request, Paciente $paciente, HcDocumento $documento): JsonResponse
    {
        $documento = $this->documentoVisible($request, $paciente, $documento);
        $datos = $request->validate([
            'texto' => ['required', 'string', 'min:5', 'max:5000'],
            'password' => ['required', 'string'],
        ]);

        $nota = $this->servicio->aclarar($documento, $request->user(), $datos['texto'], $datos['password']);

        return (new HcNotaAclaracionResource($nota->load('autor:id,nombre')))->response()->setStatusCode(201);
    }

    private function documentoVisible(Request $request, Paciente $paciente, HcDocumento $documento): HcDocumento
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        abort_unless($documento->paciente_id === $paciente->id, 404);
        // Borradores ajenos no se muestran (pueden estar incompletos o en revision por su autor).
        abort_if(! $documento->estaFirmado() && $documento->autor_id !== $request->user()->id, 404);

        return $documento;
    }

    private function visibles(Request $request, $consulta)
    {
        return $consulta->where(fn ($q) => $q->where('estado', HcDocumento::FIRMADO)->orWhere('autor_id', $request->user()->id));
    }

    private function cargar(HcDocumento $documento): HcDocumento
    {
        return $documento->load(['formatoVersion.formato:id,codigo,nombre', 'autor:id,nombre', 'area:id,codigo,nombre', 'aclaraciones.autor:id,nombre']);
    }
}
