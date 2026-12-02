<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Exceptions\ReglaNegocioException;
use App\Models\CanalAprendizaje;
use App\Models\Episodio;
use App\Models\ModalidadHoras;
use App\Models\NivelFuncionalidad;
use App\Models\ObjetivoRehabilitacion;
use App\Models\Paciente;
use App\Models\Programa;
use App\Models\ProgramaObjetivo;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\FirmaClinica;
use App\Support\Parametros;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Programa de rehabilitacion por paciente (REH-04/05/06/07).
 * - Se escribe sobre un episodio abierto de rehabilitacion. Por episodio hay a lo sumo un borrador y un vigente.
 * - El primer programa es la version 1. Con uno vigente, un borrador nuevo es su revision (version siguiente).
 * - Objetivos: solo activos del catalogo, sin repetir, hasta N por area (parametro). Se copia codigo y texto.
 * - Firmar exige modalidad, canal, funcionalidad y al menos un objetivo; estampa sello y hash, fija la vigencia y
 *   la fecha de revision (parametro en meses) y pasa el vigente anterior a reemplazado.
 * - REH-07 (propuesta del plan, a validar): la version nueva rige desde que se firma; las evoluciones ya firmadas
 *   conservan el objetivo con el que se escribieron.
 */
final class ProgramaService
{
    /** @param  array{episodio_id: int, modalidad_id?: ?int, canal_id?: ?int, nivel_funcionalidad_id?: ?int, observaciones?: ?string, objetivos?: list<int>}  $datos */
    public function crear(Paciente $paciente, User $autor, array $datos): Programa
    {
        $episodio = Episodio::whereKey($datos['episodio_id'])->where('paciente_id', $paciente->id)->first()
            ?? throw new ReglaNegocioException('El episodio no pertenece al paciente.');
        if ($episodio->servicio !== Episodio::SERVICIO_REHABILITACION || ! $episodio->estaAbierto()) {
            throw new ReglaNegocioException('El programa requiere un episodio abierto de rehabilitacion.');
        }

        $catalogos = $this->validarCatalogos($datos);
        $objetivos = $this->validarObjetivos($datos['objetivos'] ?? []);

        return DB::transaction(function () use ($paciente, $autor, $episodio, $datos, $catalogos, $objetivos): Programa {
            $existentes = Programa::where('episodio_id', $episodio->id)->lockForUpdate()->get();
            if ($existentes->contains('estado', Programa::BORRADOR)) {
                throw new ReglaNegocioException('El episodio ya tiene un programa en borrador. Termine o edite ese borrador.', 409);
            }
            $vigente = $existentes->firstWhere('estado', Programa::VIGENTE);

            $programa = Programa::create($catalogos + [
                'paciente_id' => $paciente->id,
                'episodio_id' => $episodio->id,
                'version' => ((int) $existentes->max('version')) + 1,
                'programa_anterior_id' => $vigente?->id,
                'estado' => Programa::BORRADOR,
                'observaciones' => $datos['observaciones'] ?? null,
                'autor_id' => $autor->id,
            ]);
            $this->guardarObjetivos($programa, $objetivos);

            return $programa;
        });
    }

    /** @param  array{modalidad_id?: ?int, canal_id?: ?int, nivel_funcionalidad_id?: ?int, observaciones?: ?string, objetivos?: list<int>}  $datos */
    public function actualizar(Programa $programa, User $autor, array $datos): Programa
    {
        $this->exigirAutorDeBorrador($programa, $autor);
        $catalogos = $this->validarCatalogos($datos);
        $objetivos = array_key_exists('objetivos', $datos) ? $this->validarObjetivos($datos['objetivos']) : null;

        return DB::transaction(function () use ($programa, $datos, $catalogos, $objetivos): Programa {
            $programa->update($catalogos + (array_key_exists('observaciones', $datos) ? ['observaciones' => $datos['observaciones']] : []));
            if ($objetivos !== null) {
                $this->guardarObjetivos($programa, $objetivos);
            }

            return $programa->refresh();
        });
    }

    public function firmar(Programa $programa, User $autor, string $clave): Programa
    {
        $this->exigirAutorDeBorrador($programa, $autor);

        $faltan = array_filter([
            'modalidad_id' => $programa->modalidad_id === null ? 'Seleccione la modalidad de horas.' : null,
            'canal_id' => $programa->canal_id === null ? 'Seleccione el canal de aprendizaje.' : null,
            'nivel_funcionalidad_id' => $programa->nivel_funcionalidad_id === null ? 'Seleccione la funcionalidad.' : null,
            'objetivos' => $programa->objetivos()->doesntExist() ? 'Incluya al menos un objetivo.' : null,
        ]);
        if ($faltan !== []) {
            throw ValidationException::withMessages($faltan);
        }
        // El catalogo pudo cambiar desde que se escribio el borrador.
        $this->validarCatalogos($programa->only(['modalidad_id', 'canal_id', 'nivel_funcionalidad_id']));
        $this->validarObjetivos($programa->objetivos()->pluck('objetivo_id')->all());
        if (! $programa->episodio->estaAbierto()) {
            throw new ReglaNegocioException('El episodio esta cerrado.');
        }

        $sello = FirmaClinica::sello($autor);
        FirmaClinica::verificarClave($autor, $clave, 'programas', $programa->id, $programa->paciente_id);

        return DB::transaction(function () use ($programa, $sello): Programa {
            $anterior = Programa::where('episodio_id', $programa->episodio_id)->where('estado', Programa::VIGENTE)->lockForUpdate()->first();
            $anterior?->update(['estado' => Programa::REEMPLAZADO, 'reemplazado_at' => now()]);

            $hoy = now()->startOfDay();
            $programa->fill([
                'estado' => Programa::VIGENTE,
                'resumen' => $this->resumen($programa),
                'vigente_desde' => $hoy->toDateString(),
                'revisar_en' => $hoy->copy()->addMonthsNoOverflow(Parametros::int('rehabilitacion.meses_revision_programa'))->toDateString(),
                'firmado_at' => $sello['fecha_hora'],
                'sello' => $sello,
            ]);
            $programa->firma_hash = $programa->calcularHash();
            $programa->save();

            Auditoria::registrar(AccionAuditoria::FIRMAR, 'programas', $programa->id, ['version' => $programa->version], $programa->paciente_id);

            return $programa->refresh();
        });
    }

    /** @return array{modalidad_id?: ?int, canal_id?: ?int, nivel_funcionalidad_id?: ?int} solo las claves presentes */
    private function validarCatalogos(array $datos): array
    {
        $tablas = [
            'modalidad_id' => [ModalidadHoras::class, 'La modalidad de horas no existe o esta inactiva.'],
            'canal_id' => [CanalAprendizaje::class, 'El canal de aprendizaje no existe o esta inactivo.'],
            'nivel_funcionalidad_id' => [NivelFuncionalidad::class, 'La funcionalidad no existe o esta inactiva.'],
        ];
        $valores = [];
        $errores = [];
        foreach ($tablas as $campo => [$clase, $mensaje]) {
            if (! array_key_exists($campo, $datos)) {
                continue;
            }
            $id = $datos[$campo];
            if ($id !== null && ! $clase::whereKey($id)->where('activo', true)->exists()) {
                $errores[$campo] = $mensaje;
            }
            $valores[$campo] = $id === null ? null : (int) $id;
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $valores;
    }

    /**
     * @param  list<int>  $ids  en el orden en que el profesional los eligio
     * @return list<ObjetivoRehabilitacion>
     */
    private function validarObjetivos(array $ids): array
    {
        $ids = array_map('intval', $ids);
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['objetivos' => 'Un objetivo no puede repetirse en el programa.']);
        }
        if ($ids === []) {
            return [];
        }

        $encontrados = ObjetivoRehabilitacion::with('area:id,nombre,activo')->whereKey($ids)->where('activo', true)->get()->keyBy('id');
        $faltan = array_values(array_filter($ids, fn ($id) => ! $encontrados->has($id) || ! $encontrados[$id]->area?->activo));
        if ($faltan !== []) {
            throw ValidationException::withMessages(['objetivos' => 'Objetivos inexistentes o inactivos: '.implode(', ', $faltan).'.']);
        }

        $maximo = Parametros::int('rehabilitacion.max_objetivos_por_area');
        $porArea = [];
        foreach ($ids as $id) {
            $porArea[$encontrados[$id]->area_id][] = $id;
        }
        foreach ($porArea as $ids_area) {
            if (count($ids_area) > $maximo) {
                $area = $encontrados[$ids_area[0]]->area->nombre;
                throw ValidationException::withMessages(['objetivos' => "El area {$area} admite hasta {$maximo} objetivos."]);
            }
        }

        return array_map(fn ($id) => $encontrados[$id], $ids);
    }

    /** @param  list<ObjetivoRehabilitacion>  $objetivos */
    private function guardarObjetivos(Programa $programa, array $objetivos): void
    {
        $programa->objetivos()->get()->each->delete();
        $orden = [];
        foreach ($objetivos as $o) {
            $orden[$o->area_id] = ($orden[$o->area_id] ?? 0) + 1;
            ProgramaObjetivo::create([
                'programa_id' => $programa->id, 'area_id' => $o->area_id, 'objetivo_id' => $o->id,
                'codigo' => $o->codigo, 'descripcion' => $o->descripcion, 'orden' => $orden[$o->area_id],
            ]);
        }
    }

    /** Copia de los catalogos elegidos al momento de firmar. */
    private function resumen(Programa $programa): array
    {
        $programa->load(['modalidad', 'canal', 'funcionalidad']);

        return [
            'modalidad' => ['horas_mes' => $programa->modalidad->horas_mes, 'nombre' => $programa->modalidad->nombre],
            'canal' => ['nombre' => $programa->canal->nombre, 'descripcion' => $programa->canal->descripcion],
            'funcionalidad' => ['nombre' => $programa->funcionalidad->nombre],
        ];
    }

    private function exigirAutorDeBorrador(Programa $programa, User $autor): void
    {
        if ($programa->estaFirmado()) {
            throw new ReglaNegocioException('El programa esta firmado y no se modifica. Para cambiarlo, cree una revision.');
        }
        if ($programa->autor_id !== $autor->id) {
            throw new ReglaNegocioException('Solo el autor puede editar o firmar este borrador.', 403);
        }
    }
}
