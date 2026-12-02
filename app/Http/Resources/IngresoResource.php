<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Ingreso */
class IngresoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'paciente_id' => $this->paciente_id,
            'fecha_ingreso' => optional($this->fecha_ingreso)->toIso8601String(),
            'servicio_destino' => $this->servicio_destino,
            'motivo_consulta' => $this->motivo_consulta,
            'cie10' => $this->whenLoaded('cie10', fn () => $this->cie10 ? [
                'id' => $this->cie10->id, 'codigo' => $this->cie10->codigo, 'descripcion' => $this->cie10->descripcion,
            ] : null),
            'cie10_id' => $this->cie10_id,
            'diagnostico_orden' => $this->diagnostico_orden,
            'horas_ordenadas' => $this->horas_ordenadas,
            'fecha_orden_medica' => optional($this->fecha_orden_medica)->toDateString(),
            'ips_ordenadora' => $this->ips_ordenadora,
            'usa_ruta' => (bool) $this->usa_ruta,
            'jornada' => $this->jornada,
            'dias' => $this->dias ?? [],
            'documentos' => IngresoDocumentoResource::collection($this->whenLoaded('documentos')),
            'episodios' => EpisodioResource::collection($this->whenLoaded('episodios')),
            'created_by' => $this->created_by,
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
