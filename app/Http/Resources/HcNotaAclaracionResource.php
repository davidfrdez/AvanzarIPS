<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\HcNotaAclaracion */
class HcNotaAclaracionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'hc_documento_id' => $this->hc_documento_id,
            'texto' => $this->texto,
            'autor' => $this->autor ? ['id' => $this->autor->id, 'nombre' => $this->autor->nombre] : null,
            'firmado_at' => optional($this->firmado_at)->toIso8601String(),
            'sello' => $this->sello,
        ];
    }
}
