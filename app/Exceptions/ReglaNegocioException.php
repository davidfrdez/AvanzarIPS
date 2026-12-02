<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Violacion de una regla de negocio; se responde en JSON con codigo estable `regla_negocio`. */
class ReglaNegocioException extends RuntimeException
{
    public function __construct(string $message, private readonly int $estado = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'code' => $this->estado === 403 ? 'forbidden' : 'regla_negocio',
            'message' => $this->getMessage(),
        ], $this->estado);
    }
}
