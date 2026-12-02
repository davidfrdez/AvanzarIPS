<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\HistoriaClinicaIngresoDTO;
use App\DTOs\PacienteDTO;
use App\Exceptions\ReglaNegocioException;
use App\Models\Eps;
use App\Models\HistoriaClinicaIngreso;
use App\Models\Paciente;
use App\Models\Responsable;
use App\Models\TipoDocumento;
use App\Models\User;
use App\Services\Contracts\PacienteServiceInterface;
use App\Support\AlcancePacientes;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Registro unico de pacientes (PAC-01): identificador = tipo + numero (N9). La auditoria la hace el trait Auditable.
 * Datos administrativos solamente: lo clinico va a la HC (4a.4), separacion PAC-06.
 */
final class PacienteService implements PacienteServiceInterface
{
    /** @throws Throwable */
    public function create(PacienteDTO $paciente, ?HistoriaClinicaIngresoDTO $ingreso = null, array $responsables = []): Paciente
    {
        return DB::transaction(function () use ($paciente, $ingreso, $responsables): Paciente {
            $datos = $this->normalizar($paciente->toModelArray());
            $datos['created_by'] = Auth::id();
            $datos['updated_by'] = Auth::id();

            $this->exigirDocumentoLibre($datos['tipo_documento'], $datos['cedula']);

            /** @var Paciente $model */
            $model = Paciente::create($datos);

            foreach ($responsables as $r) {
                $this->agregarResponsable($model, $r);
            }

            // Compatibilidad con la carga heredada; el ingreso clinico nuevo vive en la HC (4a.4).
            if ($ingreso instanceof HistoriaClinicaIngresoDTO) {
                HistoriaClinicaIngreso::create($ingreso->toModelArray($model->id));
            }

            return $model->fresh(['responsables', 'sede', 'epsCatalogo']) ?? $model;
        });
    }

    /** @throws Throwable */
    public function actualizar(Paciente $paciente, array $datos): Paciente
    {
        return DB::transaction(function () use ($paciente, $datos): Paciente {
            $tipo = $datos['tipo_documento'] ?? $paciente->tipo_documento;
            $numero = $datos['cedula'] ?? $paciente->cedula;

            // Cambiar el documento (p. ej. de provisional a real) exige que el nuevo no exista.
            if ($tipo !== $paciente->tipo_documento || $numero !== $paciente->cedula) {
                $datos['tipo_documento'] = $tipo;
                $datos['cedula'] = $numero;
                $this->exigirDocumentoLibre($tipo, $numero, $paciente->id);
            }

            $datos = $this->normalizar($datos + ['tipo_documento' => $tipo], $paciente);
            $datos['updated_by'] = Auth::id();

            $paciente->update($datos);

            return $paciente->refresh()->load(['responsables', 'sede', 'epsCatalogo']);
        });
    }

    public function softDelete(Paciente $paciente): bool
    {
        return (bool) $paciente->delete();
    }

    public function buscarPorDocumento(string $tipo, string $numero): ?Paciente
    {
        return Paciente::withTrashed()->where('tipo_documento', $tipo)->where('cedula', $numero)->first();
    }

    public function listar(User $usuario, array $filtros = [], int $porPagina = 25): LengthAwarePaginator
    {
        $buscar = trim((string) ($filtros['buscar'] ?? ''));

        $consulta = AlcancePacientes::filtrarPacientes(Paciente::query(), $usuario)
            ->with(['sede:id,nombre', 'epsCatalogo:id,nombre'])
            ->when($buscar !== '', function ($q) use ($buscar) {
                $q->where(function ($w) use ($buscar) {
                    // Documento: coincidencia por prefijo. Nombre: cada palabra debe aparecer en nombres o apellidos.
                    $w->where('cedula', 'like', $buscar.'%');
                    $w->orWhere(function ($n) use ($buscar) {
                        foreach (preg_split('/\s+/', $buscar) as $palabra) {
                            $n->where(fn ($p) => $p->where('nombres', 'like', "%{$palabra}%")->orWhere('apellidos', 'like', "%{$palabra}%"));
                        }
                    });
                });
            })
            ->when($filtros['sede_id'] ?? null, fn ($q, $v) => $q->where('sede_id', $v))
            ->when($filtros['eps_id'] ?? null, fn ($q, $v) => $q->where('eps_id', $v))
            ->when(isset($filtros['documento_provisional']), fn ($q) => $q->where('documento_provisional', (bool) $filtros['documento_provisional']))
            ->orderBy('apellidos')
            ->orderBy('nombres');

        return $consulta->paginate($porPagina);
    }

    public function agregarResponsable(Paciente $paciente, array $datos): Responsable
    {
        return DB::transaction(function () use ($paciente, $datos): Responsable {
            $activos = $paciente->responsables()->where('activo', true)->lockForUpdate()->get();

            if ($activos->count() >= Responsable::MAXIMO_ACTIVOS) {
                throw new ReglaNegocioException('El paciente ya tiene '.Responsable::MAXIMO_ACTIVOS.' responsables activos. Desactive uno antes de agregar otro.');
            }

            if (! empty($datos['es_firmante'])) {
                $this->quitarFirmante($paciente);
            }

            return $paciente->responsables()->create($datos + [
                'activo' => true, 'created_by' => Auth::id(), 'updated_by' => Auth::id(),
            ]);
        });
    }

    public function actualizarResponsable(Responsable $responsable, array $datos): Responsable
    {
        return DB::transaction(function () use ($responsable, $datos): Responsable {
            $reactivar = ($datos['activo'] ?? null) === true && ! $responsable->activo;
            if ($reactivar && $responsable->paciente->responsables()->where('activo', true)->count() >= Responsable::MAXIMO_ACTIVOS) {
                throw new ReglaNegocioException('El paciente ya tiene '.Responsable::MAXIMO_ACTIVOS.' responsables activos.');
            }

            if (! empty($datos['es_firmante'])) {
                $this->quitarFirmante($responsable->paciente, $responsable->id);
            }
            // Un responsable desactivado deja de ser firmante.
            if (($datos['activo'] ?? null) === false) {
                $datos['es_firmante'] = false;
            }

            $responsable->update($datos + ['updated_by' => Auth::id()]);

            return $responsable->refresh();
        });
    }

    private function quitarFirmante(Paciente $paciente, ?int $excepto = null): void
    {
        // Uno a uno para que cada cambio quede en la auditoria.
        $paciente->responsables()->where('es_firmante', true)
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto))
            ->get()->each(fn (Responsable $r) => $r->update(['es_firmante' => false, 'updated_by' => Auth::id()]));
    }

    /**
     * Tipo provisional => numero generado y marca `documento_provisional`. EPS del catalogo => se copia su nombre a
     * la columna heredada `eps` para no romper reportes y PDF existentes.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos, ?Paciente $actual = null): array
    {
        $tipo = TipoDocumento::where('codigo', $datos['tipo_documento'])->first();
        if (! $tipo || (! $tipo->activo && $datos['tipo_documento'] !== $actual?->tipo_documento)) {
            throw new ReglaNegocioException('Tipo de documento no valido.');
        }

        if ($tipo->es_provisional) {
            $yaProvisional = $actual && $actual->documento_provisional && $actual->tipo_documento === $tipo->codigo;
            $datos['cedula'] = $yaProvisional ? $actual->cedula : $this->numeroProvisional($tipo->codigo);
            $datos['documento_provisional'] = true;
        } else {
            $datos['documento_provisional'] = false;
            if (empty($datos['cedula']) && ! $actual) {
                throw new ReglaNegocioException('El numero de documento es obligatorio para este tipo.');
            }
        }

        if (! empty($datos['eps_id'])) {
            $datos['eps'] = Eps::whereKey($datos['eps_id'])->value('nombre');
        }

        return $datos;
    }

    private function numeroProvisional(string $tipo): string
    {
        do {
            $numero = 'P'.now()->format('ymd').strtoupper(Str::random(6));
        } while (Paciente::withTrashed()->where('tipo_documento', $tipo)->where('cedula', $numero)->exists());

        return $numero;
    }

    private function exigirDocumentoLibre(string $tipo, ?string $numero, ?int $excepto = null): void
    {
        if ($numero === null || $numero === '') {
            return;
        }

        $existente = Paciente::withTrashed()->where('tipo_documento', $tipo)->where('cedula', $numero)
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto))->first();

        if ($existente) {
            // PAC-01: un solo registro por paciente; si fue dado de baja se restaura, no se duplica.
            throw new ReglaNegocioException($existente->trashed()
                ? 'Ya existe un paciente con este documento, dado de baja. Debe restaurarse en lugar de crear uno nuevo.'
                : 'Ya existe un paciente registrado con este tipo y numero de documento.', 409);
        }
    }
}
