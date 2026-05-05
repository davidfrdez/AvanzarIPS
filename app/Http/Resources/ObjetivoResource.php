<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Objetivo */
class ObjetivoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'especialidad_id' => $this->especialidad_id,
            'especialidad' => $this->whenLoaded('especialidad', fn () => $this->especialidad ? [
                'id'     => $this->especialidad->id,
                'nombre' => $this->especialidad->nombre,
            ] : null),
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            'actividades' => ActividadResource::collection($this->whenLoaded('actividades')),
        ];
    }
}
