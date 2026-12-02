<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cie10 extends Model
{
    protected $table = 'cie10';

    protected $fillable = ['codigo', 'descripcion', 'sexo_aplica', 'edad_minima', 'edad_maxima', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'edad_minima' => 'integer', 'edad_maxima' => 'integer'];
    }

    /** Valida si el diagnostico aplica a un paciente segun las restricciones del catalogo (null = sin restriccion). */
    public function aplicaA(?string $sexo, ?int $edad): bool
    {
        if ($this->sexo_aplica && $sexo && strtoupper($sexo) !== $this->sexo_aplica) {
            return false;
        }
        if ($edad !== null && $this->edad_minima !== null && $edad < $this->edad_minima) {
            return false;
        }

        return ! ($edad !== null && $this->edad_maxima !== null && $edad > $this->edad_maxima);
    }
}
