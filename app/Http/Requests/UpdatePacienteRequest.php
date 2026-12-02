<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\AlcancePacientes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Actualizacion de datos administrativos (PAC-07). Los responsables tienen sus propias rutas. */
final class UpdatePacienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tienePermiso('pacientes.editar');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reglas = StorePacienteRequest::reglasAdministrativas(false);
        // Al editar, el numero solo es obligatorio si se cambia el tipo a uno no provisional.
        $reglas['cedula'] = ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'];

        return $reglas;
    }

    public function after(): array
    {
        return [function (Validator $v): void {
            if ($this->filled('sede_id') && ! AlcancePacientes::puedeUsarSede($this->user(), (int) $this->input('sede_id'))) {
                $v->errors()->add('sede_id', 'No tiene asignada esta sede.');
            }
            if ($this->filled('tipo_documento') && ! StorePacienteRequest::esProvisional((string) $this->input('tipo_documento')) && ! $this->filled('cedula')) {
                $paciente = $this->route('paciente');
                if ($paciente && ($paciente->documento_provisional || $paciente->tipo_documento !== $this->input('tipo_documento'))) {
                    $v->errors()->add('cedula', 'Indique el número de documento.');
                }
            }
        }];
    }
}
