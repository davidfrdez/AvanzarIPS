<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Exceptions\ReglaNegocioException;
use App\Models\Episodio;
use App\Models\Formato;
use App\Models\FormatoVersion;
use App\Support\Auditoria;
use App\Support\EsquemaFormato;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Formatos configurables de documentos clinicos (HC-11). Flujo: crear formato -> version borrador (esquema)
 * -> publicar. Una version publicada no se edita; para cambiarla se crea otra. Retirar deja de ofrecerla para
 * documentos nuevos; los firmados la siguen referenciando.
 */
class FormatoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $formatos = Formato::query()
            ->when(! $request->boolean('todos'), fn ($q) => $q->where('activo', true))
            ->with(['versiones' => fn ($q) => $q->orderBy('version')])
            ->orderBy('nombre')->get();

        return response()->json(['data' => $formatos->map(fn (Formato $f) => $this->formato($f))]);
    }

    public function show(Formato $formato): JsonResponse
    {
        return response()->json(['data' => $this->formato($formato->load(['versiones' => fn ($q) => $q->orderBy('version')]), true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:40', 'regex:/^[A-Z][A-Z0-9_]*$/', Rule::unique('formatos', 'codigo')],
            'nombre' => ['required', 'string', 'max:150'],
            'tipo_documento' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'],
            'servicio' => ['nullable', Rule::in(Episodio::SERVICIOS)],
        ]);

        $formato = Formato::create($datos + ['activo' => true]);

        return response()->json(['data' => $this->formato($formato->load('versiones'))], 201);
    }

    public function update(Request $request, Formato $formato): JsonResponse
    {
        // El codigo y el tipo no cambian: los documentos los referencian.
        $datos = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:150'],
            'servicio' => ['sometimes', 'nullable', Rule::in(Episodio::SERVICIOS)],
            'activo' => ['sometimes', 'boolean'],
        ]);
        $formato->update($datos);

        return response()->json(['data' => $this->formato($formato->load('versiones'))]);
    }

    public function crearVersion(Request $request, Formato $formato): JsonResponse
    {
        $esquema = $this->esquemaValido($request);

        $version = DB::transaction(function () use ($formato, $esquema, $request): FormatoVersion {
            if ($formato->versiones()->where('estado', FormatoVersion::BORRADOR)->lockForUpdate()->exists()) {
                throw new ReglaNegocioException('Ya hay una version en borrador; editela o publiquela.', 409);
            }

            return $formato->versiones()->create([
                'version' => (int) $formato->versiones()->max('version') + 1,
                'esquema' => $esquema,
                'estado' => FormatoVersion::BORRADOR,
                'created_by' => $request->user()->id,
            ]);
        });

        return response()->json(['data' => $this->version($version, true)], 201);
    }

    public function actualizarVersion(Request $request, Formato $formato, FormatoVersion $version): JsonResponse
    {
        abort_unless($version->formato_id === $formato->id, 404);
        if ($version->estado !== FormatoVersion::BORRADOR) {
            throw new ReglaNegocioException('Solo se edita una version en borrador.');
        }
        $version->update(['esquema' => $this->esquemaValido($request)]);

        return response()->json(['data' => $this->version($version->refresh(), true)]);
    }

    public function publicar(Request $request, Formato $formato, FormatoVersion $version): JsonResponse
    {
        abort_unless($version->formato_id === $formato->id, 404);
        if ($version->estado !== FormatoVersion::BORRADOR) {
            throw new ReglaNegocioException('Solo se publica una version en borrador.');
        }
        $version->update(['estado' => FormatoVersion::PUBLICADA, 'publicada_at' => now(), 'publicada_por' => $request->user()->id]);
        Auditoria::registrar(AccionAuditoria::PUBLICAR, 'formato_versiones', $version->id, ['formato_id' => $formato->id, 'version' => $version->version]);

        return response()->json(['data' => $this->version($version->refresh(), true)]);
    }

    public function retirar(Formato $formato, FormatoVersion $version): JsonResponse
    {
        abort_unless($version->formato_id === $formato->id, 404);
        if ($version->estado !== FormatoVersion::PUBLICADA) {
            throw new ReglaNegocioException('Solo se retira una version publicada.');
        }
        $version->update(['estado' => FormatoVersion::RETIRADA]);

        return response()->json(['data' => $this->version($version->refresh(), true)]);
    }

    private function esquemaValido(Request $request): array
    {
        $request->validate(['esquema' => ['required', 'array']]);
        $errores = EsquemaFormato::validarEsquema($request->input('esquema'));
        if ($errores !== []) {
            throw ValidationException::withMessages(['esquema' => $errores]);
        }

        return $request->input('esquema');
    }

    private function formato(Formato $f, bool $conEsquema = false): array
    {
        return [
            'id' => $f->id, 'codigo' => $f->codigo, 'nombre' => $f->nombre, 'tipo_documento' => $f->tipo_documento,
            'servicio' => $f->servicio, 'activo' => $f->activo,
            'version_vigente' => $f->versiones->where('estado', FormatoVersion::PUBLICADA)->max('version'),
            'versiones' => $f->versiones->map(fn (FormatoVersion $v) => $this->version($v, $conEsquema))->values(),
        ];
    }

    private function version(FormatoVersion $v, bool $conEsquema): array
    {
        $datos = [
            'id' => $v->id, 'version' => $v->version, 'estado' => $v->estado,
            'publicada_at' => optional($v->publicada_at)->toIso8601String(),
        ];

        return $conEsquema ? $datos + ['esquema' => $v->esquema] : $datos;
    }
}
