<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Support\HashFirma;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Escala aplicada y firmada por el profesional. Inmutable: un error se corrige aplicando la escala de nuevo. */
class EscalaAplicada extends Model
{
    use Auditable;

    public const TIPO_WEEFIM = 'weefim';

    protected $table = 'escalas_aplicadas';

    protected $fillable = [
        'historia_clinica_id', 'paciente_id', 'episodio_id', 'tipo', 'fecha_aplicacion', 'puntajes', 'resultado',
        'observaciones', 'profesional_id', 'firmado_at', 'sello', 'firma_hash',
    ];

    protected function casts(): array
    {
        return [
            'fecha_aplicacion' => 'date', 'puntajes' => 'array', 'resultado' => 'array',
            'sello' => 'array', 'firmado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ReglaNegocioException('La escala firmada no se modifica; aplique la escala de nuevo.'));
        static::deleting(fn () => throw new ReglaNegocioException('Las escalas aplicadas no se eliminan.'));
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profesional_id');
    }

    /** Hash de los datos firmados (recalculable para verificar integridad). */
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
        return [
            $this->paciente_id, $this->tipo, optional($this->fecha_aplicacion)->toDateString(),
            $this->puntajes, $this->resultado, $this->observaciones, $this->sello,
        ];
    }
}
