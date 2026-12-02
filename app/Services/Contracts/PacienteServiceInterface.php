<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\DTOs\HistoriaClinicaIngresoDTO;
use App\DTOs\PacienteDTO;
use App\Models\Paciente;
use App\Models\Responsable;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface PacienteServiceInterface
{
    /** @param list<array<string, mixed>> $responsables */
    public function create(PacienteDTO $paciente, ?HistoriaClinicaIngresoDTO $ingreso = null, array $responsables = []): Paciente;

    /** @param array<string, mixed> $datos campos administrativos validados */
    public function actualizar(Paciente $paciente, array $datos): Paciente;

    public function softDelete(Paciente $paciente): bool;

    public function buscarPorDocumento(string $tipo, string $numero): ?Paciente;

    /** @param array<string, mixed> $filtros */
    public function listar(User $usuario, array $filtros = [], int $porPagina = 25): LengthAwarePaginator;

    /** @param array<string, mixed> $datos */
    public function agregarResponsable(Paciente $paciente, array $datos): Responsable;

    /** @param array<string, mixed> $datos */
    public function actualizarResponsable(Responsable $responsable, array $datos): Responsable;
}
