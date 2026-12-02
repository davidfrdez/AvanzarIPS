<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\SinBorrado;
use Illuminate\Database\Eloquent\Model;

/** Plantilla de texto de evolucion con campos {{campo}} (EVO-03). Se desactiva; no se borra. */
class PlantillaEvolucion extends Model
{
    use Auditable;
    use SinBorrado;

    public const PATRON_CAMPO = '/\{\{\s*([\p{L}0-9_ ]{1,40}?)\s*\}\}/u';

    protected $table = 'plantillas_evolucion';

    protected $fillable = ['area_id', 'objetivo_id', 'nombre', 'texto', 'activo', 'created_by'];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'area_id' => 'integer', 'objetivo_id' => 'integer'];
    }

    /** @return list<string> nombres de los campos a completar, en orden y sin repetir */
    public function campos(): array
    {
        preg_match_all(self::PATRON_CAMPO, $this->texto, $m);

        return array_values(array_unique(array_map('trim', $m[1])));
    }
}
