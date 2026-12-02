<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Exceptions\ReglaNegocioException;
use App\Models\Episodio;
use App\Models\EscalaAplicada;
use App\Models\HistoriaClinica;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Support\AlcancePacientes;
use App\Support\Auditoria;
use App\Support\FirmaClinica;
use App\Support\WeeFim;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Escalas aplicadas (4a.6, HC-07). Hoy solo WeeFIM; otras escalas dependen de N15.
 * Se registran firmadas en un solo paso (contrasena del profesional) y el resultado lo calcula el servidor:
 * cualquier total o porcentaje enviado por el cliente se ignora.
 */
class EscalaController extends Controller
{
    public function definicion(): JsonResponse
    {
        return response()->json(['data' => WeeFim::definicion()]);
    }

    public function index(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);

        $escalas = EscalaAplicada::where('paciente_id', $paciente->id)->with('profesional:id,nombre')
            ->orderByDesc('fecha_aplicacion')->orderByDesc('id')->get();

        return response()->json(['data' => $escalas->map(fn (EscalaAplicada $e) => $this->escala($e, false))]);
    }

    public function show(Request $request, Paciente $paciente, EscalaAplicada $escala): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        abort_unless($escala->paciente_id === $paciente->id, 404);

        return response()->json(['data' => $this->escala($escala->load('profesional:id,nombre'), true)]);
    }

    public function store(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate([
            'tipo' => ['required', 'in:'.EscalaAplicada::TIPO_WEEFIM],
            'fecha_aplicacion' => ['required', 'date', 'before_or_equal:today'],
            'episodio_id' => ['sometimes', 'nullable', 'integer'],
            'puntajes' => ['required', 'array'],
            'observaciones' => ['nullable', 'string', 'max:5000'],
            'password' => ['required', 'string'],
        ]);

        if ($errores = WeeFim::validar($datos['puntajes'])) {
            throw ValidationException::withMessages($errores);
        }
        if (! Ingreso::where('paciente_id', $paciente->id)->exists()) {
            throw new ReglaNegocioException('El paciente no tiene ingreso administrativo.');
        }
        $episodioId = $datos['episodio_id'] ?? null;
        if ($episodioId !== null && ! Episodio::whereKey($episodioId)->where('paciente_id', $paciente->id)->where('estado', '!=', Episodio::ESTADO_CERRADO)->exists()) {
            throw new ReglaNegocioException('El episodio no pertenece al paciente o esta cerrado.');
        }

        $usuario = $request->user();
        $sello = FirmaClinica::sello($usuario);
        FirmaClinica::verificarClave($usuario, $datos['password'], 'escalas_aplicadas', 0, $paciente->id);

        $escala = DB::transaction(function () use ($paciente, $usuario, $datos, $episodioId, $sello): EscalaAplicada {
            $hc = HistoriaClinica::firstOrCreate(['paciente_id' => $paciente->id], ['abierta_at' => now(), 'created_by' => $usuario->id]);

            // Solo los 18 items, en el orden de la escala.
            $puntajes = [];
            foreach (array_keys(WeeFim::ITEMS) as $codigo) {
                $puntajes[$codigo] = (int) $datos['puntajes'][$codigo];
            }

            $escala = new EscalaAplicada([
                'historia_clinica_id' => $hc->id,
                'paciente_id' => $paciente->id,
                'episodio_id' => $episodioId,
                'tipo' => EscalaAplicada::TIPO_WEEFIM,
                'fecha_aplicacion' => $datos['fecha_aplicacion'],
                'puntajes' => $puntajes,
                'resultado' => WeeFim::calcular($puntajes),
                'observaciones' => $datos['observaciones'] ?? null,
                'profesional_id' => $usuario->id,
                'firmado_at' => $sello['fecha_hora'],
                'sello' => $sello,
            ]);
            $escala->firma_hash = $escala->calcularHash();
            $escala->save();

            Auditoria::registrar(AccionAuditoria::FIRMAR, 'escalas_aplicadas', $escala->id, ['tipo' => $escala->tipo], $paciente->id);

            return $escala;
        });

        return response()->json(['data' => $this->escala($escala->refresh()->load('profesional:id,nombre'), true)], 201);
    }

    private function escala(EscalaAplicada $e, bool $detalle): array
    {
        $base = [
            'id' => $e->id,
            'paciente_id' => $e->paciente_id,
            'episodio_id' => $e->episodio_id,
            'tipo' => $e->tipo,
            'fecha_aplicacion' => optional($e->fecha_aplicacion)->toDateString(),
            'resultado' => $e->resultado,
            'profesional' => $e->profesional ? ['id' => $e->profesional->id, 'nombre' => $e->profesional->nombre] : null,
            'firmado_at' => optional($e->firmado_at)->toIso8601String(),
        ];

        return $detalle ? $base + [
            'puntajes' => $e->puntajes,
            'observaciones' => $e->observaciones,
            'sello' => $e->sello,
            'integridad_valida' => hash_equals((string) $e->firma_hash, $e->calcularHash()),
        ] : $base;
    }
}
