<?php

declare(strict_types=1);

namespace App\Traits;

use App\Exceptions\ReglaNegocioException;

/** Catalogos que nunca se borran (REH-02): solo se desactivan con `activo`. */
trait SinBorrado
{
    public static function bootSinBorrado(): void
    {
        static::deleting(function (): void {
            throw new ReglaNegocioException('Este catalogo no se borra: desactiva el registro.');
        });
    }
}
