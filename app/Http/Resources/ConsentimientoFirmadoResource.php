<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ConsentimientoFirmado  La imagen de la firma nunca se devuelve: solo va dentro del PDF. */
class ConsentimientoFirmadoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $plantilla = $this->version?->plantilla;

        return [
            'id' => $this->id,
            'paciente_id' => $this->paciente_id,
            'episodio_id' => $this->episodio_id,
            'plantilla' => $plantilla ? ['codigo' => $plantilla->codigo, 'nombre' => $plantilla->nombre] : null,
            'version' => $this->version?->version,
            'estado' => $this->estado,
            'firmante' => [
                'tipo' => $this->firmante_tipo,
                'responsable_id' => $this->responsable_id,
                'nombre' => $this->firmante_nombre,
                'documento' => $this->firmante_documento,
                'parentesco' => $this->firmante_parentesco,
            ],
            'observacion' => $this->observacion,
            'registrado_at' => optional($this->registrado_at)->toIso8601String(),
            'registrado_por' => $this->registradoPor ? ['id' => $this->registradoPor->id, 'nombre' => $this->registradoPor->nombre] : null,
            'tiene_pdf' => $this->pdf_adjunto_id !== null,
            'pdf_hash' => $this->pdf_hash,
            'texto_hash' => $this->texto_hash,
            'revocado_at' => optional($this->revocado_at)->toIso8601String(),
            'motivo_revocacion' => $this->motivo_revocacion,
        ];
    }
}
