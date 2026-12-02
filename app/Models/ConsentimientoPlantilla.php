<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Plantilla de consentimiento (HC-04). El texto vive en sus versiones; sin version publicada no se firma (N10). */
class ConsentimientoPlantilla extends Model
{
    use Auditable;

    protected $table = 'consentimiento_plantillas';

    protected $fillable = ['codigo', 'nombre', 'servicio', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(ConsentimientoVersion::class, 'plantilla_id');
    }

    public function versionVigente(): ?ConsentimientoVersion
    {
        return $this->versiones()->where('estado', ConsentimientoVersion::PUBLICADA)->orderByDesc('version')->first();
    }
}
