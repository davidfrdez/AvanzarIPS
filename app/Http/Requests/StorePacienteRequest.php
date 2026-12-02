<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\DTOs\PacienteDTO;
use App\Enums\Sexo;
use App\Models\TipoDocumento;
use App\Support\AlcancePacientes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

/**
 * Registro administrativo del paciente (Admision). No acepta datos clinicos: el ingreso clinico es un documento
 * de la HC que diligencia el profesional (N19, PAC-06).
 */
final class StorePacienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tienePermiso('pacientes.crear');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::reglasAdministrativas(true) + self::reglasResponsables();
    }

    /** @return array<string, mixed> */
    public static function reglasAdministrativas(bool $creando): array
    {
        $req = $creando ? 'required' : 'sometimes';

        return [
            'tipo_documento' => [$req, 'string', Rule::exists('tipos_documento', 'codigo')->where('activo', true)],
            // Con tipo provisional el numero lo genera el sistema; con los demas es obligatorio.
            'cedula' => [
                Rule::requiredIf(fn () => request()->has('tipo_documento') && ! self::esProvisional((string) request('tipo_documento'))),
                'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/',
            ],
            'nombres' => [$req, 'string', 'max:150'],
            'apellidos' => [$req, 'string', 'max:150'],
            'fecha_nacimiento' => [$req, 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'sexo' => [$req, 'string', new Enum(Sexo::class)],
            'direccion' => [$req, 'string', 'max:255'],
            'barrio' => [$req, 'string', 'max:120'],
            'telefono' => [$req, 'string', 'max:30'],
            'correo' => ['sometimes', 'nullable', 'email:rfc', 'max:150'],
            'ocupacion' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sede_id' => [$req, 'integer', Rule::exists('sedes', 'id')->where('activo', true)],
            'eps_id' => [$creando ? 'required_without:eps' : 'sometimes', 'nullable', 'integer', Rule::exists('eps', 'id')->where('activo', true)],
            // Texto libre heredado; solo si la EPS aun no esta en el catalogo.
            'eps' => ['sometimes', 'nullable', 'string', 'max:120'],
            'regimen_salud' => ['sometimes', 'nullable', 'string', 'max:60'],
            'categoria_eps' => ['sometimes', 'nullable', 'string', 'max:60'],
        ];
    }

    /** @return array<string, mixed> */
    public static function reglasResponsables(string $prefijo = 'responsables.*.'): array
    {
        $base = $prefijo === '' ? [] : ['responsables' => ['sometimes', 'array', 'max:2']];

        return $base + [
            $prefijo.'nombre' => ['required', 'string', 'max:200'],
            $prefijo.'parentesco' => ['required', 'string', 'max:60'],
            $prefijo.'tipo_documento' => ['nullable', 'string', Rule::exists('tipos_documento', 'codigo')],
            $prefijo.'numero_documento' => ['nullable', 'string', 'max:20'],
            $prefijo.'telefono' => ['nullable', 'string', 'max:30'],
            $prefijo.'correo' => ['nullable', 'email:rfc', 'max:150'],
            $prefijo.'es_firmante' => ['sometimes', 'boolean'],
        ];
    }

    public static function esProvisional(string $codigo): bool
    {
        return (bool) TipoDocumento::where('codigo', $codigo)->value('es_provisional');
    }

    public function after(): array
    {
        return [function (Validator $v): void {
            $firmantes = collect($this->input('responsables', []))->filter(fn ($r) => ! empty($r['es_firmante']))->count();
            if ($firmantes > 1) {
                $v->errors()->add('responsables', 'Solo un responsable puede ser firmante.');
            }
            if ($this->filled('sede_id') && ! AlcancePacientes::puedeUsarSede($this->user(), (int) $this->input('sede_id'))) {
                $v->errors()->add('sede_id', 'No tiene asignada esta sede.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'fecha_nacimiento.before_or_equal' => 'La fecha de nacimiento no puede ser posterior a hoy.',
            'cedula.required' => 'El número de documento es obligatorio para este tipo de documento.',
            'eps_id.required_without' => 'Seleccione la EPS.',
            'responsables.max' => 'Máximo 2 responsables.',
        ];
    }

    public function toPacienteDTO(): PacienteDTO
    {
        $datos = $this->safe()->except('responsables');

        return PacienteDTO::fromArray($datos + ['cedula' => $datos['cedula'] ?? '']);
    }

    /** @return list<array<string, mixed>> */
    public function responsables(): array
    {
        return array_values($this->validated('responsables', []));
    }
}
