<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Cronograma;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Models\Sesion;
use App\Services\CronogramaService;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cronograma mensual y sesiones (4b.4). Permiso + alcance por sede en cada ruta.
 * El listado del mes y la carga por lote son para la coordinacion; el resto va por paciente.
 */
class CronogramaController extends Controller
{
    public function __construct(private readonly CronogramaService $servicio)
    {
    }

    /** Cronogramas de un mes (para la coordinacion), con su resumen de horas. */
    public function mes(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'sede_id' => ['sometimes', 'integer'],
        ]);

        $consulta = Cronograma::where('anio', $datos['anio'])->where('mes', $datos['mes'])
            ->with('paciente:id,nombres,apellidos,tipo_documento,cedula,sede_id')->orderBy('id');
        AlcancePacientes::filtrarPorPaciente($consulta, $request->user());
        if (isset($datos['sede_id'])) {
            $consulta->whereIn('paciente_id', fn ($q) => $q->select('id')->from('pacientes')->where('sede_id', $datos['sede_id']));
        }

        return response()->json(['data' => $consulta->get()->map(fn (Cronograma $c) => $this->cronograma($c, false))]);
    }

    public function index(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $lista = Cronograma::where('paciente_id', $paciente->id)->orderByDesc('anio')->orderByDesc('mes')->get();

        return response()->json(['data' => $lista->map(fn (Cronograma $c) => $this->cronograma($c, false))]);
    }

    public function show(Request $request, Paciente $paciente, Cronograma $cronograma): JsonResponse
    {
        $this->propio($request, $paciente, $cronograma);

        return response()->json(['data' => $this->cronograma($cronograma, true)]);
    }

    public function store(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate($this->reglas(true) + [
            'episodio_id' => ['required', 'integer'],
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $cronograma = $this->servicio->crear($paciente, $request->user(), $datos);

        return response()->json(['data' => $this->cronograma($cronograma, true)], 201);
    }

    /** Regenera el cronograma con dias, hora o sesiones por dia nuevos. */
    public function update(Request $request, Paciente $paciente, Cronograma $cronograma): JsonResponse
    {
        $this->propio($request, $paciente, $cronograma);
        $datos = $request->validate($this->reglas(false));

        return response()->json(['data' => $this->cronograma($this->servicio->regenerar($cronograma, $request->user(), $datos), true)]);
    }

    public function lote(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.paciente_id' => ['required', 'integer'],
            'items.*.episodio_id' => ['required', 'integer'],
            'items.*.dias' => ['required', 'array', 'min:1'],
            'items.*.dias.*' => [Rule::in(Ingreso::DIAS)],
            'items.*.hora_inicio' => ['required', 'date_format:H:i'],
            'items.*.sesiones_por_dia' => ['required', 'integer', 'min:1', 'max:8'],
        ]);

        $usuario = $request->user();
        $creados = $this->servicio->lote($usuario, (int) $datos['anio'], (int) $datos['mes'], $datos['items'],
            fn (Paciente $p) => AlcancePacientes::puedeVer($usuario, $p));

        return response()->json(['data' => array_map(fn (Cronograma $c) => $this->cronograma($c, false), $creados)], 201);
    }

    public function agregarSesion(Request $request, Paciente $paciente, Cronograma $cronograma): JsonResponse
    {
        $this->propio($request, $paciente, $cronograma);
        $datos = $request->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'hora_inicio' => ['required', 'date_format:H:i']]);

        return response()->json(['data' => $this->servicio->agregarSesion($cronograma, $request->user(), $datos['fecha'], $datos['hora_inicio'])], 201);
    }

    public function cancelarSesion(Request $request, Sesion $sesion): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $sesion->paciente_id);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']]);

        return response()->json(['data' => $this->servicio->cancelar($sesion, $datos['motivo'])]);
    }

    public function reprogramarSesion(Request $request, Sesion $sesion): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $sesion->paciente_id);
        $datos = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'motivo' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        [$original, $nueva] = $this->servicio->reprogramar($sesion, $request->user(), $datos['fecha'], $datos['hora_inicio'], $datos['motivo']);

        return response()->json(['data' => ['original' => $original, 'nueva' => $nueva]], 201);
    }

    /** @return array<string, list<mixed>> */
    private function reglas(bool $crear): array
    {
        $req = $crear ? 'required' : 'sometimes';

        return [
            'dias' => [$req, 'array', 'min:1'],
            'dias.*' => ['distinct', Rule::in(Ingreso::DIAS)],
            'hora_inicio' => [$req, 'date_format:H:i'],
            'sesiones_por_dia' => [$req, 'integer', 'min:1', 'max:8'],
            'observaciones' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    private function propio(Request $request, Paciente $paciente, Cronograma $cronograma): void
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        abort_unless($cronograma->paciente_id === $paciente->id, 404);
    }

    /** @return array<string, mixed> */
    private function cronograma(Cronograma $c, bool $conSesiones): array
    {
        $base = $c->only(['id', 'paciente_id', 'episodio_id', 'anio', 'mes', 'dias', 'hora_inicio', 'sesiones_por_dia', 'observaciones'])
            + ['resumen' => $this->servicio->resumen($c)];
        if ($c->relationLoaded('paciente') && $c->paciente) {
            $base['paciente'] = [
                'id' => $c->paciente->id, 'nombre' => trim($c->paciente->nombres.' '.$c->paciente->apellidos),
                'documento' => trim($c->paciente->tipo_documento.' '.$c->paciente->cedula),
            ];
        }

        return $conSesiones ? $base + ['sesiones' => $c->sesiones()->get()] : $base;
    }
}
