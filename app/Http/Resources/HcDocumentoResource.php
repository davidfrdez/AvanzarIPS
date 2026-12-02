<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\HistoriaClinicaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\HcDocumento */
class HcDocumentoResource extends JsonResource
{
    private bool $conContenido = true;

    /** Version para el indice de la HC: sin contenido clinico ni esquema. */
    public function sinContenido(): self
    {
        $this->conContenido = false;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $version = $this->formatoVersion;

        $base = [
            'id' => $this->id,
            'paciente_id' => $this->paciente_id,
            'episodio_id' => $this->episodio_id,
            'area' => $this->area_id !== null && $this->area ? ['id' => $this->area->id, 'codigo' => $this->area->codigo, 'nombre' => $this->area->nombre] : null,
            'tipo' => $this->tipo,
            'estado' => $this->estado,
            'formato' => $version?->formato ? ['codigo' => $version->formato->codigo, 'nombre' => $version->formato->nombre] : null,
            'formato_version' => $version?->version,
            'autor' => $this->autor ? ['id' => $this->autor->id, 'nombre' => $this->autor->nombre] : null,
            'firmado_at' => optional($this->firmado_at)->toIso8601String(),
            'sello' => $this->sello,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];

        if (! $this->conContenido) {
            return $base + ['aclaraciones_count' => (int) ($this->aclaraciones_count ?? 0)];
        }

        return $base + [
            'esquema' => $version?->esquema,
            'contenido' => $this->contenido,
            'integridad_valida' => $this->estaFirmado() ? HistoriaClinicaService::integridadValida($this->resource) : null,
            'aclaraciones' => HcNotaAclaracionResource::collection($this->whenLoaded('aclaraciones')),
        ];
    }
}
