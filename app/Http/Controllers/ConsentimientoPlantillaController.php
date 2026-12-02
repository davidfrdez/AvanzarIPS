<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Exceptions\ReglaNegocioException;
use App\Models\ConsentimientoPlantilla;
use App\Models\ConsentimientoVersion;
use App\Models\Episodio;
use App\Support\Auditoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Plantillas de consentimiento y sus versiones de texto (HC-04, N10). El texto lo carga quien tenga
 * `consentimientos.gestionar` a partir del documento vigente de la institucion; el sistema no propone textos.
 */
class ConsentimientoPlantillaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $plantillas = ConsentimientoPlantilla::query()
            ->when(! $request->boolean('todos'), fn ($q) => $q->where('activo', true))
            ->with(['versiones' => fn ($q) => $q->orderBy('version')])->orderBy('nombre')->get();

        return response()->json(['data' => $plantillas->map(fn ($p) => $this->plantilla($p, $request->boolean('con_texto')))]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:40', 'regex:/^[A-Z][A-Z0-9_]*$/', Rule::unique('consentimiento_plantillas', 'codigo')],
            'nombre' => ['required', 'string', 'max:150'],
            'servicio' => ['nullable', Rule::in(Episodio::SERVICIOS)],
        ]);

        return response()->json(['data' => $this->plantilla(ConsentimientoPlantilla::create($datos + ['activo' => true])->load('versiones'))], 201);
    }

    public function update(Request $request, ConsentimientoPlantilla $plantilla): JsonResponse
    {
        $plantilla->update($request->validate([
            'nombre' => ['sometimes', 'string', 'max:150'],
            'servicio' => ['sometimes', 'nullable', Rule::in(Episodio::SERVICIOS)],
            'activo' => ['sometimes', 'boolean'],
        ]));

        return response()->json(['data' => $this->plantilla($plantilla->load('versiones'))]);
    }

    public function crearVersion(Request $request, ConsentimientoPlantilla $plantilla): JsonResponse
    {
        $datos = $request->validate(['texto' => ['required', 'string', 'min:20', 'max:100000']]);

        $version = DB::transaction(function () use ($plantilla, $datos, $request): ConsentimientoVersion {
            if ($plantilla->versiones()->where('estado', ConsentimientoVersion::BORRADOR)->lockForUpdate()->exists()) {
                throw new ReglaNegocioException('Ya hay una version en borrador; editela o publiquela.', 409);
            }

            return $plantilla->versiones()->create([
                'version' => (int) $plantilla->versiones()->max('version') + 1,
                'texto' => $datos['texto'],
                'estado' => ConsentimientoVersion::BORRADOR,
                'created_by' => $request->user()->id,
            ]);
        });

        return response()->json(['data' => $this->version($version, true)], 201);
    }

    public function actualizarVersion(Request $request, ConsentimientoPlantilla $plantilla, ConsentimientoVersion $version): JsonResponse
    {
        $this->dePlantilla($plantilla, $version, ConsentimientoVersion::BORRADOR, 'Solo se edita una version en borrador.');
        $version->update($request->validate(['texto' => ['required', 'string', 'min:20', 'max:100000']]));

        return response()->json(['data' => $this->version($version->refresh(), true)]);
    }

    public function publicar(Request $request, ConsentimientoPlantilla $plantilla, ConsentimientoVersion $version): JsonResponse
    {
        $this->dePlantilla($plantilla, $version, ConsentimientoVersion::BORRADOR, 'Solo se publica una version en borrador.');
        $version->update(['estado' => ConsentimientoVersion::PUBLICADA, 'publicada_at' => now(), 'publicada_por' => $request->user()->id]);
        Auditoria::registrar(AccionAuditoria::PUBLICAR, 'consentimiento_versiones', $version->id, ['plantilla_id' => $plantilla->id, 'version' => $version->version]);

        return response()->json(['data' => $this->version($version->refresh(), true)]);
    }

    public function retirar(ConsentimientoPlantilla $plantilla, ConsentimientoVersion $version): JsonResponse
    {
        $this->dePlantilla($plantilla, $version, ConsentimientoVersion::PUBLICADA, 'Solo se retira una version publicada.');
        $version->update(['estado' => ConsentimientoVersion::RETIRADA]);

        return response()->json(['data' => $this->version($version->refresh(), true)]);
    }

    private function dePlantilla(ConsentimientoPlantilla $p, ConsentimientoVersion $v, string $estado, string $mensaje): void
    {
        abort_unless($v->plantilla_id === $p->id, 404);
        if ($v->estado !== $estado) {
            throw new ReglaNegocioException($mensaje);
        }
    }

    private function plantilla(ConsentimientoPlantilla $p, bool $conTexto = false): array
    {
        return [
            'id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'servicio' => $p->servicio, 'activo' => $p->activo,
            'version_vigente' => $p->versiones->where('estado', ConsentimientoVersion::PUBLICADA)->max('version'),
            'versiones' => $p->versiones->map(fn ($v) => $this->version($v, $conTexto))->values(),
        ];
    }

    private function version(ConsentimientoVersion $v, bool $conTexto): array
    {
        $datos = ['id' => $v->id, 'version' => $v->version, 'estado' => $v->estado, 'texto_hash' => $v->texto_hash,
            'publicada_at' => optional($v->publicada_at)->toIso8601String()];

        return $conTexto ? $datos + ['texto' => $v->texto] : $datos;
    }
}
