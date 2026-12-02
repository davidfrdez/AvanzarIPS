<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Responsable */
class ResponsableResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'paciente_id' => $this->paciente_id,
            'nombre' => $this->nombre,
            'parentesco' => $this->parentesco,
            'tipo_documento' => $this->tipo_documento,
            'numero_documento' => $this->numero_documento,
            'telefono' => $this->telefono,
            'correo' => $this->correo,
            'es_firmante' => (bool) $this->es_firmante,
            'activo' => (bool) $this->activo,
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
