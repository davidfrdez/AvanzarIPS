<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ReglaNegocioException;
use App\Models\Adjunto;
use App\Models\DocumentoIngreso;
use App\Models\Episodio;
use App\Models\Ingreso;
use App\Models\IngresoDocumento;
use App\Models\Paciente;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ingreso administrativo (N19 paso 1) y episodios (PAC-04/05). La auditoria la hace el trait Auditable.
 * Reglas:
 * - Un ingreso por paciente (PAC-01); el destino abre los episodios del servicio o de ambos.
 * - Por servicio, a lo sumo un episodio abierto (activo o en pausa). Cerrado es definitivo.
 * - Cambiar de servicio (PAC-05) = abrir un episodio en el otro servicio, con origen; la HC sigue siendo una.
 */
final class IngresoService
{
    public const DISCO = 'local'; // storage/app/private: nunca se sirve publicamente

    public function crear(Paciente $paciente, array $datos): Ingreso
    {
        return DB::transaction(function () use ($paciente, $datos): Ingreso {
            if (Ingreso::where('paciente_id', $paciente->id)->lockForUpdate()->exists()) {
                throw new ReglaNegocioException('El paciente ya tiene un ingreso. Para cambiar de servicio abra un episodio nuevo.', 409);
            }

            $ingreso = Ingreso::create($datos + [
                'paciente_id' => $paciente->id,
                'fecha_ingreso' => $datos['fecha_ingreso'] ?? now(),
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            // Checklist con todos los documentos activos, sin revisar.
            DocumentoIngreso::where('activo', true)->orderBy('orden')->get()
                ->each(fn (DocumentoIngreso $d) => $ingreso->documentos()->create(['documento_ingreso_id' => $d->id, 'updated_by' => Auth::id()]));

            foreach (Ingreso::serviciosDe($ingreso->servicio_destino) as $servicio) {
                $this->abrirEpisodio($paciente, $servicio, null, $ingreso);
            }

            return $this->cargar($ingreso);
        });
    }

    public function actualizar(Ingreso $ingreso, array $datos): Ingreso
    {
        // El destino inicial no se reescribe: los cambios de servicio quedan como episodios (trazabilidad PAC-05).
        unset($datos['servicio_destino']);
        $ingreso->update($datos + ['updated_by' => Auth::id()]);

        return $this->cargar($ingreso->refresh());
    }

    public function marcarDocumento(Ingreso $ingreso, DocumentoIngreso $documento, array $datos): IngresoDocumento
    {
        $item = $this->item($ingreso, $documento);
        $item->update($datos + ['updated_by' => Auth::id()]);

        return $item->refresh()->load(['documento', 'adjunto']);
    }

    public function adjuntar(Ingreso $ingreso, DocumentoIngreso $documento, UploadedFile $archivo): IngresoDocumento
    {
        $item = $this->item($ingreso, $documento);

        // Nombre aleatorio en disco privado; el original solo se usa al descargar.
        $ruta = $archivo->storeAs('adjuntos/'.now()->format('Y/m'), Str::uuid()->toString().'.'.$archivo->extension(), self::DISCO);
        if ($ruta === false) {
            throw new ReglaNegocioException('No fue posible guardar el archivo.', 500);
        }

        try {
            return DB::transaction(function () use ($item, $ingreso, $archivo, $ruta): IngresoDocumento {
                $adjunto = Adjunto::create([
                    'paciente_id' => $ingreso->paciente_id,
                    'propietario_type' => $item->getMorphClass(),
                    'propietario_id' => $item->id,
                    'disco' => self::DISCO,
                    'ruta' => $ruta,
                    'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 255),
                    'mime' => (string) $archivo->getMimeType(),
                    'tamano' => (int) $archivo->getSize(),
                    'hash' => hash_file('sha256', Storage::disk(self::DISCO)->path($ruta)),
                    'created_by' => Auth::id(),
                ]);

                // El adjunto anterior (si lo hay) no se borra: queda vinculado a su propietario como historico.
                $item->update([
                    'adjunto_id' => $adjunto->id,
                    'estado' => $item->estado ?? 'SI',
                    'updated_by' => Auth::id(),
                ]);

                return $item->refresh()->load(['documento', 'adjunto']);
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISCO)->delete($ruta);
            throw $e;
        }
    }

    public function abrirEpisodio(Paciente $paciente, string $servicio, ?int $origenId = null, ?Ingreso $ingreso = null): Episodio
    {
        return DB::transaction(function () use ($paciente, $servicio, $origenId, $ingreso): Episodio {
            $ingreso ??= Ingreso::where('paciente_id', $paciente->id)->first();
            if (! $ingreso) {
                throw new ReglaNegocioException('El paciente no tiene ingreso administrativo. Registre el ingreso primero.');
            }

            $abierto = Episodio::where('paciente_id', $paciente->id)->where('servicio', $servicio)
                ->where('estado', '!=', Episodio::ESTADO_CERRADO)->lockForUpdate()->exists();
            if ($abierto) {
                throw new ReglaNegocioException('El paciente ya tiene un episodio abierto en este servicio.', 409);
            }

            if ($origenId !== null && ! Episodio::whereKey($origenId)->where('paciente_id', $paciente->id)->exists()) {
                throw new ReglaNegocioException('El episodio de origen no pertenece al paciente.');
            }

            return Episodio::create([
                'paciente_id' => $paciente->id,
                'ingreso_id' => $ingreso->id,
                'servicio' => $servicio,
                'estado' => Episodio::ESTADO_ACTIVO,
                'abierto_at' => now(),
                'origen_episodio_id' => $origenId,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);
        });
    }

    public function cambiarEstado(Episodio $episodio, string $estado, ?string $motivo = null): Episodio
    {
        if (! $episodio->estaAbierto()) {
            throw new ReglaNegocioException('El episodio esta cerrado. Para volver al servicio abra un episodio nuevo.');
        }

        $cambios = ['estado' => $estado, 'updated_by' => Auth::id()];
        if ($estado === Episodio::ESTADO_CERRADO) {
            if (trim((string) $motivo) === '') {
                throw new ReglaNegocioException('Indique el motivo de cierre.');
            }
            $cambios += ['cerrado_at' => now(), 'motivo_cierre' => $motivo];
        }

        $episodio->update($cambios);

        return $episodio->refresh();
    }

    public function cargar(Ingreso $ingreso): Ingreso
    {
        return $ingreso->load([
            'documentos' => fn ($q) => $q->join('documentos_ingreso', 'documentos_ingreso.id', '=', 'ingreso_documentos.documento_ingreso_id')
                ->orderBy('documentos_ingreso.orden')->select('ingreso_documentos.*'),
            'documentos.documento', 'documentos.adjunto', 'episodios', 'cie10:id,codigo,descripcion',
        ]);
    }

    /** Item del checklist; si el documento se agrego al catalogo despues del ingreso, se crea. */
    private function item(Ingreso $ingreso, DocumentoIngreso $documento): IngresoDocumento
    {
        return IngresoDocumento::firstOrCreate(
            ['ingreso_id' => $ingreso->id, 'documento_ingreso_id' => $documento->id],
            ['updated_by' => Auth::id()],
        );
    }
}
