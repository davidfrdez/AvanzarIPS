<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Support\HashFirma;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Programa de rehabilitacion de un episodio (REH-04). Versionado: borrador -> vigente -> reemplazado.
 * Un borrador lo edita solo su autor. Firmado es inmutable: lo unico permitido despues es pasar de vigente a
 * reemplazado cuando se firma la version siguiente. Nunca se borra.
 */
class Programa extends Model
{
    use Auditable;

    public const BORRADOR = 'borrador';

    public const VIGENTE = 'vigente';

    public const REEMPLAZADO = 'reemplazado';

    protected $table = 'programas';

    protected $fillable = [
        'paciente_id', 'episodio_id', 'version', 'programa_anterior_id', 'estado', 'modalidad_id', 'canal_id',
        'nivel_funcionalidad_id', 'observaciones', 'autor_id', 'resumen', 'vigente_desde', 'revisar_en',
        'firmado_at', 'sello', 'firma_hash', 'reemplazado_at',
    ];

    protected function casts(): array
    {
        return [
            'resumen' => 'array', 'sello' => 'array', 'vigente_desde' => 'date', 'revisar_en' => 'date',
            'firmado_at' => 'datetime', 'reemplazado_at' => 'datetime', 'version' => 'integer',
            'paciente_id' => 'integer', 'episodio_id' => 'integer', 'autor_id' => 'integer',
            'modalidad_id' => 'integer', 'canal_id' => 'integer', 'nivel_funcionalidad_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $p): void {
            $original = $p->getOriginal('estado');
            if ($original === self::BORRADOR) {
                return;
            }
            $cambios = array_keys($p->getDirty());
            $soloReemplazo = $original === self::VIGENTE && $p->estado === self::REEMPLAZADO
                && array_diff($cambios, ['estado', 'reemplazado_at', 'updated_at']) === [];
            if (! $soloReemplazo) {
                throw new ReglaNegocioException('El programa firmado no se modifica. Para cambiarlo, cree una revision.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Los programas no se eliminan.'));
    }

    public function objetivos(): HasMany
    {
        return $this->hasMany(ProgramaObjetivo::class)->orderBy('area_id')->orderBy('orden');
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(Episodio::class);
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function modalidad(): BelongsTo
    {
        return $this->belongsTo(ModalidadHoras::class, 'modalidad_id');
    }

    public function canal(): BelongsTo
    {
        return $this->belongsTo(CanalAprendizaje::class, 'canal_id');
    }

    public function funcionalidad(): BelongsTo
    {
        return $this->belongsTo(NivelFuncionalidad::class, 'nivel_funcionalidad_id');
    }

    public function estaFirmado(): bool
    {
        return $this->estado !== self::BORRADOR;
    }

    /** Hash de lo firmado: datos del programa, copia de catalogos, objetivos y sello. */
    public function calcularHash(): string
    {
        return HashFirma::de($this->partesFirmadas());
    }

    public function integridadValida(): bool
    {
        return $this->estaFirmado() && HashFirma::coincide($this->firma_hash, $this->partesFirmadas());
    }

    private function partesFirmadas(): array
    {
        $objetivos = $this->objetivos()->get()
            ->map(fn (ProgramaObjetivo $o) => [$o->area_id, $o->objetivo_id, $o->codigo, $o->descripcion, $o->orden])->all();

        return [
            $this->id, $this->paciente_id, $this->episodio_id, $this->version, $this->modalidad_id, $this->canal_id,
            $this->nivel_funcionalidad_id, $this->observaciones, $this->resumen,
            optional($this->vigente_desde)->toDateString(), optional($this->revisar_en)->toDateString(),
            $objetivos, $this->sello,
        ];
    }
}
