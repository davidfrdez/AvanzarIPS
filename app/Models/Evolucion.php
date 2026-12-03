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
 * Evolucion de una sesion de rehabilitacion (EVO-01). Borrador del autor -> firmada (inmutable) -> anulada con
 * motivo. Lo unico permitido sobre una firmada es anularla. Nunca se borra.
 */
class Evolucion extends Model
{
    use Auditable;

    public const BORRADOR = 'borrador';

    public const FIRMADA = 'firmada';

    public const ANULADA = 'anulada';

    public const TIPOS = ['individual', 'grupal'];

    public const LOGROS = ['logra', 'no_logra'];

    protected $table = 'evoluciones';

    protected $fillable = [
        'sesion_id', 'paciente_id', 'episodio_id', 'area_id', 'programa_id', 'numero_sesion', 'tipo', 'sin_novedad',
        'observaciones', 'estado', 'autor_id', 'version', 'firmado_at', 'sello', 'firma_hash', 'anulada_at',
        'anulada_por', 'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'sello' => 'array', 'sin_novedad' => 'boolean', 'firmado_at' => 'datetime', 'anulada_at' => 'datetime',
            'sesion_id' => 'integer', 'paciente_id' => 'integer', 'episodio_id' => 'integer', 'area_id' => 'integer',
            'programa_id' => 'integer', 'numero_sesion' => 'integer', 'autor_id' => 'integer', 'version' => 'integer',
            'anulada_por' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $e): void {
            $original = $e->getOriginal('estado');
            if ($original === self::BORRADOR) {
                return;
            }
            $soloAnulacion = $original === self::FIRMADA && $e->estado === self::ANULADA
                && array_diff(array_keys($e->getDirty()), ['estado', 'anulada_at', 'anulada_por', 'motivo_anulacion', 'updated_at']) === [];
            if (! $soloAnulacion) {
                throw new ReglaNegocioException('La evolucion ya no se modifica ('.$original.'). Solo se anula una firmada.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Las evoluciones no se eliminan: se anulan con motivo.'));
    }

    public function objetivos(): HasMany
    {
        return $this->hasMany(EvolucionObjetivo::class)->orderBy('orden');
    }

    public function sesion(): BelongsTo
    {
        return $this->belongsTo(Sesion::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaIntervencion::class, 'area_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class);
    }

    public function calcularHash(): string
    {
        return HashFirma::de($this->partesFirmadas());
    }

    public function integridadValida(): bool
    {
        return HashFirma::coincide($this->firma_hash, $this->partesFirmadas());
    }

    private function partesFirmadas(): array
    {
        $objetivos = $this->objetivos()->get()->map(fn (EvolucionObjetivo $o) => [
            $o->programa_objetivo_id, $o->objetivo_id, $o->codigo, $o->descripcion, $o->apoyo, $o->actividad, $o->logro, $o->orden,
        ])->all();

        return [
            $this->id, $this->sesion_id, $this->paciente_id, $this->episodio_id, $this->area_id, $this->programa_id,
            $this->numero_sesion, $this->tipo, $this->sin_novedad, $this->observaciones, $objetivos, $this->sello,
        ];
    }
}
