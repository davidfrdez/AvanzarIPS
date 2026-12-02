<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Formato configurable de documento clinico (HC-11). El contenido vive en sus versiones. */
class Formato extends Model
{
    use Auditable;

    protected $table = 'formatos';

    protected $fillable = ['codigo', 'nombre', 'tipo_documento', 'servicio', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(FormatoVersion::class);
    }

    /** Ultima version publicada (la que se usa para documentos nuevos). */
    public function versionVigente(): ?FormatoVersion
    {
        return $this->versiones()->where('estado', FormatoVersion::PUBLICADA)->orderByDesc('version')->first();
    }
}
