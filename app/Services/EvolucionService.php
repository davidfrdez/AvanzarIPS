<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Exceptions\ReglaNegocioException;
use App\Models\Evolucion;
use App\Models\EvolucionObjetivo;
use App\Models\Programa;
use App\Models\ProgramaObjetivo;
use App\Models\Sesion;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\FirmaClinica;
use App\Support\Parametros;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Evolucion por sesion (EVO-01..07, 09).
 * - Solo el profesional asignado a la sesion la escribe, y solo desde N minutos antes del fin (N7, parametro).
 * - Una evolucion no anulada por sesion. El area debe tener objetivos en el programa vigente del episodio y solo se
 *   usan esos objetivos (EVO-04). Cada fila: apoyo, una actividad y logra / no logra.
 * - Regla de repeticion (N6, parametro): un objetivo no puede aparecer en mas de N evoluciones firmadas seguidas del
 *   mismo paciente y area.
 * - Borrador con guardado automatico y control de version: si otra pestana o equipo guardo antes, responde 409.
 * - Firmar: contrasena + sello + hash; numero de sesion consecutivo por episodio y area; la sesion pasa a atendida.
 *   Si el programa cambio de version desde que se abrio el borrador, se exige anularlo y escribir otro (REH-07).
 * - Anular: el autor, con motivo; una firmada ademas pide contrasena. La sesion no se reabre; se puede escribir otra
 *   evolucion para la misma sesion.
 */
final class EvolucionService
{
    public function crear(Sesion $sesion, User $autor, int $areaId, ?string $tipo): Evolucion
    {
        $this->exigirAsignada($sesion, $autor);
        $this->exigirVentana($sesion);
        $programa = $this->programaVigente($sesion->episodio_id);
        if (! $programa->objetivos()->where('area_id', $areaId)->exists()) {
            throw ValidationException::withMessages(['area_id' => 'El programa vigente no tiene objetivos de esa area.']);
        }

        return DB::transaction(function () use ($sesion, $autor, $areaId, $tipo, $programa): Evolucion {
            if (Evolucion::where('sesion_id', $sesion->id)->where('estado', '!=', Evolucion::ANULADA)->lockForUpdate()->exists()) {
                throw new ReglaNegocioException('La sesion ya tiene una evolucion. Abra esa o anulela.', 409);
            }

            return Evolucion::create([
                'sesion_id' => $sesion->id, 'paciente_id' => $sesion->paciente_id, 'episodio_id' => $sesion->episodio_id,
                'area_id' => $areaId, 'programa_id' => $programa->id,
                'tipo' => $tipo ?? ($sesion->asignacion?->grupo ? 'grupal' : 'individual'),
                'estado' => Evolucion::BORRADOR, 'autor_id' => $autor->id, 'version' => 1,
            ]);
        });
    }

    /**
     * Guardado (automatico o manual) del borrador.
     *
     * @param  array{version: int, tipo?: string, sin_novedad?: bool, observaciones?: ?string, objetivos?: list<array{programa_objetivo_id: int, apoyo?: ?string, actividad?: ?string, logro?: ?string}>}  $datos
     */
    public function guardar(Evolucion $evolucion, User $autor, array $datos): Evolucion
    {
        $this->exigirAutorDeBorrador($evolucion, $autor);
        $filas = array_key_exists('objetivos', $datos) ? $this->validarFilas($evolucion, $datos['objetivos']) : null;

        return DB::transaction(function () use ($evolucion, $datos, $filas): Evolucion {
            $actual = Evolucion::whereKey($evolucion->id)->lockForUpdate()->value('version');
            if ((int) $actual !== (int) $datos['version']) {
                throw new ReglaNegocioException('La evolucion se guardo desde otra pestana o equipo. Recargue antes de seguir.', 409);
            }
            $evolucion->fill(array_intersect_key($datos, array_flip(['tipo', 'sin_novedad', 'observaciones'])));
            $evolucion->version = (int) $actual + 1;
            $evolucion->save();

            if ($filas !== null) {
                $evolucion->objetivos()->get()->each->delete();
                foreach ($filas as $i => [$po, $fila]) {
                    EvolucionObjetivo::create([
                        'evolucion_id' => $evolucion->id, 'programa_objetivo_id' => $po->id, 'objetivo_id' => $po->objetivo_id,
                        'codigo' => $po->codigo, 'descripcion' => $po->descripcion, 'apoyo' => $this->texto($fila['apoyo'] ?? null),
                        'actividad' => $this->texto($fila['actividad'] ?? null), 'logro' => $fila['logro'] ?? null, 'orden' => $i + 1,
                    ]);
                }
            }

            return $evolucion->refresh();
        });
    }

    public function firmar(Evolucion $evolucion, User $autor, string $clave): Evolucion
    {
        $this->exigirAutorDeBorrador($evolucion, $autor);
        $sesion = $evolucion->sesion;
        $this->exigirVentana($sesion);
        if ($this->programaVigente($evolucion->episodio_id)->id !== $evolucion->programa_id) {
            throw new ReglaNegocioException('El programa del paciente cambio de version. Anule este borrador y escriba la evolucion con el programa vigente.', 409);
        }

        $filas = $evolucion->objetivos()->get();
        $errores = [];
        if ($filas->isEmpty()) {
            $errores['objetivos'] = 'Registre al menos un objetivo.';
        }
        foreach ($filas as $i => $f) {
            if ($f->actividad === null) {
                $errores["objetivos.{$i}.actividad"] = "Fila {$f->codigo}: registre la actividad.";
            }
            if ($f->logro === null) {
                $errores["objetivos.{$i}.logro"] = "Fila {$f->codigo}: indique si logra o no logra.";
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        $this->exigirSinRepeticion($evolucion, $filas->pluck('objetivo_id')->all());

        $sello = FirmaClinica::sello($autor);
        FirmaClinica::verificarClave($autor, $clave, 'evoluciones', $evolucion->id, $evolucion->paciente_id);

        return DB::transaction(function () use ($evolucion, $sesion, $sello): Evolucion {
            $ultimo = (int) Evolucion::where('episodio_id', $evolucion->episodio_id)->where('area_id', $evolucion->area_id)
                ->whereNotNull('numero_sesion')->lockForUpdate()->max('numero_sesion');
            $evolucion->fill([
                'estado' => Evolucion::FIRMADA, 'numero_sesion' => $ultimo + 1, 'firmado_at' => $sello['fecha_hora'], 'sello' => $sello,
            ]);
            $evolucion->firma_hash = $evolucion->calcularHash();
            $evolucion->save();

            if ($sesion->estado === Sesion::EN_CURSO) {
                $sesion->update(['estado' => Sesion::ATENDIDA]);
            }
            Auditoria::registrar(AccionAuditoria::FIRMAR, 'evoluciones', $evolucion->id, ['numero_sesion' => $evolucion->numero_sesion], $evolucion->paciente_id);

            return $evolucion->refresh();
        });
    }

    public function anular(Evolucion $evolucion, User $autor, string $motivo, ?string $clave): Evolucion
    {
        if ($evolucion->estado === Evolucion::ANULADA) {
            throw new ReglaNegocioException('La evolucion ya esta anulada.');
        }
        if ($evolucion->autor_id !== $autor->id) {
            throw new ReglaNegocioException('Solo el autor anula su evolucion.', 403);
        }
        if ($evolucion->estado === Evolucion::FIRMADA) {
            FirmaClinica::verificarClave($autor, (string) $clave, 'evoluciones', $evolucion->id, $evolucion->paciente_id);
        }

        $evolucion->update([
            'estado' => Evolucion::ANULADA, 'anulada_at' => now(), 'anulada_por' => $autor->id, 'motivo_anulacion' => $motivo,
        ]);

        return $evolucion->refresh();
    }

    /** Objetivos del programa vigente para el area, marcando los que hoy no se pueden usar por la regla de repeticion. */
    public function objetivosDisponibles(Evolucion $evolucion): array
    {
        $bloqueados = $this->bloqueadosPorRepeticion($evolucion);

        return ProgramaObjetivo::where('programa_id', $evolucion->programa_id)->where('area_id', $evolucion->area_id)
            ->orderBy('orden')->get()->map(fn (ProgramaObjetivo $o) => [
                'programa_objetivo_id' => $o->id, 'objetivo_id' => $o->objetivo_id, 'codigo' => $o->codigo, 'descripcion' => $o->descripcion,
                'bloqueado_por_repeticion' => in_array($o->objetivo_id, $bloqueados, true),
            ])->all();
    }

    /** @return list<int> objetivos presentes en las ultimas N evoluciones firmadas seguidas del paciente y area */
    private function bloqueadosPorRepeticion(Evolucion $evolucion): array
    {
        $n = Parametros::int('rehabilitacion.max_sesiones_consecutivas_objetivo');
        $ultimas = Evolucion::where('paciente_id', $evolucion->paciente_id)->where('area_id', $evolucion->area_id)
            ->where('estado', Evolucion::FIRMADA)->whereKeyNot($evolucion->id)
            ->orderByDesc('firmado_at')->orderByDesc('id')->limit($n)->pluck('id');
        if ($ultimas->count() < $n) {
            return [];
        }
        $conjuntos = $ultimas->map(fn ($id) => EvolucionObjetivo::where('evolucion_id', $id)->pluck('objetivo_id')->all());

        return array_values(array_intersect(...$conjuntos->all()));
    }

    private function exigirSinRepeticion(Evolucion $evolucion, array $objetivos): void
    {
        $repetidos = array_intersect($objetivos, $this->bloqueadosPorRepeticion($evolucion));
        if ($repetidos !== []) {
            $n = Parametros::int('rehabilitacion.max_sesiones_consecutivas_objetivo');
            $codigos = $evolucion->objetivos()->whereIn('objetivo_id', $repetidos)->pluck('codigo')->implode(', ');
            throw ValidationException::withMessages(['objetivos' => "Los objetivos {$codigos} ya se trabajaron en las ultimas {$n} sesiones seguidas del area. Elija otro."]);
        }
    }

    /** @return list<array{0: ProgramaObjetivo, 1: array}> */
    private function validarFilas(Evolucion $evolucion, array $filas): array
    {
        $ids = array_map(fn ($f) => (int) $f['programa_objetivo_id'], $filas);
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['objetivos' => 'Un objetivo no se repite en la misma evolucion.']);
        }
        $permitidos = ProgramaObjetivo::where('programa_id', $evolucion->programa_id)->where('area_id', $evolucion->area_id)
            ->whereKey($ids)->get()->keyBy('id');
        $resultado = [];
        foreach ($filas as $i => $f) {
            $po = $permitidos->get((int) $f['programa_objetivo_id'])
                ?? throw ValidationException::withMessages(["objetivos.{$i}.programa_objetivo_id" => 'Solo objetivos del programa vigente para el area de la evolucion.']);
            $resultado[] = [$po, $f];
        }

        return $resultado;
    }

    private function exigirAsignada(Sesion $sesion, User $autor): void
    {
        if (! in_array($sesion->estado, [Sesion::EN_CURSO, Sesion::ATENDIDA], true) || $sesion->asignacion?->profesional_id !== $autor->id) {
            throw new ReglaNegocioException('La evolucion la escribe el profesional asignado a la sesion.', 403);
        }
    }

    private function exigirVentana(Sesion $sesion): void
    {
        $desde = $sesion->finAt()->subMinutes(Parametros::int('agenda.minutos_habilitacion_evolucion'));
        if (now()->lessThan($desde)) {
            throw new ReglaNegocioException('La evolucion se habilita a las '.$desde->format('H:i').' (antes del fin de la sesion).');
        }
    }

    private function programaVigente(int $episodioId): Programa
    {
        return Programa::where('episodio_id', $episodioId)->where('estado', Programa::VIGENTE)->first()
            ?? throw new ReglaNegocioException('El episodio no tiene programa vigente firmado.');
    }

    private function exigirAutorDeBorrador(Evolucion $evolucion, User $autor): void
    {
        if ($evolucion->estado !== Evolucion::BORRADOR) {
            throw new ReglaNegocioException('La evolucion esta '.$evolucion->estado.' y no se modifica.');
        }
        if ($evolucion->autor_id !== $autor->id) {
            throw new ReglaNegocioException('Solo el autor edita o firma este borrador.', 403);
        }
    }

    private function texto(?string $valor): ?string
    {
        $valor = $valor === null ? null : trim($valor);

        return $valor === '' ? null : $valor;
    }
}
