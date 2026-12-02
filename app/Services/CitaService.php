<?php

namespace App\Services;

use App\Models\Cita;
use Illuminate\Support\Facades\DB;

class CitaService
{
    public function createCita(array $data)
    {
        // La auditoria de creacion la registra el trait Auditable de Cita (sin duplicados).
        return DB::transaction(fn () => Cita::create($data));
    }
}
