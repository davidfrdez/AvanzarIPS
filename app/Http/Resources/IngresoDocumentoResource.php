<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\IngresoDocumento */
class IngresoDocumentoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->documento?->codigo,
            'nombre' => $this->documento?->nombre,
            'estado' => $this->estado,
            'observacion' => $this->observacion,
            // Sin ruta en disco: el archivo solo se obtiene por la descarga auditada.
            'adjunto' => $this->adjunto ? [
                'id' => $this->adjunto->id,
                'nombre' => $this->adjunto->nombre_original,
                'mime' => $this->adjunto->mime,
                'tamano' => $this->adjunto->tamano,
                'subido_at' => optional($this->adjunto->created_at)->toIso8601String(),
            ] : null,
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
