<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/** Historial append-only: no admite UPDATE ni DELETE. */
class ParametroHistorial extends Model
{
    protected $table = 'parametros_historial';

    public $timestamps = false;

    protected $fillable = ['clave', 'valor_anterior', 'valor_nuevo', 'usuario_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new RuntimeException('El historial de parametros es inmodificable.'));
        static::deleting(fn () => throw new RuntimeException('El historial de parametros es inmodificable.'));
    }
}
