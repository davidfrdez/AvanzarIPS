<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ImportPacientesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->tienePermiso('pacientes.crear');
    }

    /** @return array<string, ValidationRule|array<int, mixed>|string> */
    public function rules(): array
    {
        return [
            // Todas las filas del archivo quedan en esta sede (alcance por sede, decision 39).
            'sede_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('sedes', 'id')->where('activo', true)],
            'archivo' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'max:5120', // 5 MB
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'archivo.required' => 'Debes adjuntar el archivo Excel en el campo "archivo".',
            'archivo.mimes' => 'El archivo debe tener extensión .xlsx o .xls.',
            'archivo.max' => 'El archivo no puede superar los 5 MB.',
            'sede_id.required' => 'Seleccione la sede a la que pertenecen los pacientes.',
        ];
    }

    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $v): void {
            if ($this->filled('sede_id') && ! \App\Support\AlcancePacientes::puedeUsarSede($this->user(), (int) $this->input('sede_id'))) {
                $v->errors()->add('sede_id', 'No tiene asignada esta sede.');
            }
        }];
    }
}
