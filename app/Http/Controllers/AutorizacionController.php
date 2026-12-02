<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\ReglaNegocioException;
use App\Models\Autorizacion;
use App\Models\Episodio;
use App\Models\Paciente;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Autorizaciones de horas de la EPS por episodio de rehabilitacion (4b.4). Se corrigen mientras estan activas y
 * se anulan con motivo; nunca se borran. CUPS es texto libre hasta resolver N3.
 */
class AutorizacionController extends Controller
{
    public function index(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);

        $lista = Autorizacion::where('paciente_id', $paciente->id)->with('eps:id,nombre')
            ->orderByDesc('vigencia_desde')->orderByDesc('id')->get();

        return response()->json(['data' => $lista]);
    }

    public function store(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate($this->reglas(true) + ['episodio_id' => ['required', 'integer']]);

        $episodio = Episodio::whereKey($datos['episodio_id'])->where('paciente_id', $paciente->id)->first()
            ?? throw new ReglaNegocioException('El episodio no pertenece al paciente.');
        if ($episodio->servicio !== Episodio::SERVICIO_REHABILITACION || ! $episodio->estaAbierto()) {
            throw new ReglaNegocioException('La autorizacion requiere un episodio abierto de rehabilitacion.');
        }
        $this->exigirUnica($episodio->id, $datos['numero']);

        $autorizacion = Autorizacion::create($datos + [
            'paciente_id' => $paciente->id,
            'eps_id' => $datos['eps_id'] ?? $paciente->eps_id,
            'estado' => Autorizacion::ACTIVA,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $autorizacion->refresh()->load('eps:id,nombre')], 201);
    }

    public function update(Request $request, Paciente $paciente, Autorizacion $autorizacion): JsonResponse
    {
        $this->propia($request, $paciente, $autorizacion);
        $datos = $request->validate($this->reglas(false));

        $desde = $datos['vigencia_desde'] ?? $autorizacion->vigencia_desde->toDateString();
        $hasta = $datos['vigencia_hasta'] ?? $autorizacion->vigencia_hasta->toDateString();
        if ($hasta < $desde) {
            throw ValidationException::withMessages(['vigencia_hasta' => 'La vigencia termina antes de empezar.']);
        }
        if (isset($datos['numero'])) {
            $this->exigirUnica($autorizacion->episodio_id, $datos['numero'], $autorizacion->id);
        }

        $autorizacion->update($datos);

        return response()->json(['data' => $autorizacion->refresh()->load('eps:id,nombre')]);
    }

    public function anular(Request $request, Paciente $paciente, Autorizacion $autorizacion): JsonResponse
    {
        $this->propia($request, $paciente, $autorizacion);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:1000']]);

        $autorizacion->update(['estado' => Autorizacion::ANULADA, 'motivo_anulacion' => $datos['motivo']]);

        return response()->json(['data' => $autorizacion->refresh()]);
    }

    /** @return array<string, list<mixed>> */
    private function reglas(bool $crear): array
    {
        $req = $crear ? 'required' : 'sometimes';

        return [
            'eps_id' => ['sometimes', 'nullable', 'integer', Rule::exists('eps', 'id')->where('activo', true)],
            'numero' => [$req, 'string', 'max:50'],
            'horas_autorizadas' => [$req, 'integer', 'min:1', 'max:744'],
            'cups' => ['sometimes', 'nullable', 'string', 'max:20'],
            'vigencia_desde' => [$req, 'date'],
            'vigencia_hasta' => [$req, 'date', $crear ? 'after_or_equal:vigencia_desde' : 'date'],
            'observaciones' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    private function exigirUnica(int $episodioId, string $numero, ?int $excepto = null): void
    {
        $existe = Autorizacion::where('episodio_id', $episodioId)->where('numero', $numero)
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto))->exists();
        if ($existe) {
            throw ValidationException::withMessages(['numero' => 'Ese numero de autorizacion ya esta registrado en el episodio.']);
        }
    }

    private function propia(Request $request, Paciente $paciente, Autorizacion $autorizacion): void
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        abort_unless($autorizacion->paciente_id === $paciente->id, 404);
    }
}
