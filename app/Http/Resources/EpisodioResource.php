<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Episodio */
class EpisodioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'paciente_id' => $this->paciente_id,
            'ingreso_id' => $this->ingreso_id,
            'servicio' => $this->servicio,
            'estado' => $this->estado,
            'abierto_at' => optional($this->abierto_at)->toIso8601String(),
            'cerrado_at' => optional($this->cerrado_at)->toIso8601String(),
            'motivo_cierre' => $this->motivo_cierre,
            'origen_episodio_id' => $this->origen_episodio_id,
        ];
    }
}
