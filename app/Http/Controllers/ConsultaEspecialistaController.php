<?php

namespace App\Http\Controllers;

use App\Models\ConsultaEspecialista;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ConsultaEspecialistaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $consultas = \App\Support\AlcancePacientes::filtrarPorPaciente(ConsultaEspecialista::with(['paciente', 'medico', 'especialidad']), $request->user())->get();
        return response()->json(['status' => 'success', 'data' => $consultas]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'paciente_id' => 'required|integer|exists:pacientes,id',
            'especialidad_id' => 'required|integer|exists:especialidades,id',
            'motivo_consulta' => 'required|string',
            'examen_mental' => 'nullable|string',
            'diagnostico' => 'required|string',
            'concepto' => 'required|string',
            'escala_eeag' => 'nullable|string|max:255',
            'firma_electronica' => 'required|string',
        ]);

        \App\Support\AlcancePacientes::exigir($request->user(), (int) $validated['paciente_id']);

        // El cast 'encrypted' del modelo se encarga de cifrar.
        $consulta = ConsultaEspecialista::create([
            ...$validated,
            'medico_id' => $request->user()->id,
            'fecha_hora' => now(),
        ]);

        return response()->json([
            'status' => 'success', 
            'message' => 'Consulta de especialista guardada y encriptada.',
            'data' => $consulta
        ], 201);
    }
}
