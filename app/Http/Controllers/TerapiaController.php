<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ResultadoTerapia;
use App\Models\Terapia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TerapiaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $terapias = \App\Support\AlcancePacientes::filtrarPorPaciente(Terapia::with(['paciente', 'profesional', 'objetivo', 'resultados']), $request->user())->get();
        return response()->json(['status' => 'success', 'data' => $terapias]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null || !$user->tienePermiso('terapias.registrar')) {
            return response()->json(['message' => 'This action is unauthorized.'], 403);
        }

        $validated = $request->validate([
            'paciente_id' => 'required|integer|exists:pacientes,id',
            'objetivo_id' => 'required|integer|exists:objetivos,id',
            'actividad_id' => 'required|integer|exists:actividades,id',
            'especialidad_id' => 'required|integer|exists:especialidades,id',
            'firma_electronica' => 'required|string',
            'fecha_hora' => 'nullable|date',
            'resultados' => 'required|array',
            'resultados.*.respuesta_id' => 'required|integer|exists:respuestas,id',
            'resultados.*.marcado' => 'required|boolean',
            'resultados.*.notas_libres' => 'nullable|string',
        ]);

        \App\Support\AlcancePacientes::exigir($request->user(), (int) $validated['paciente_id']);

        // Se permiten varias terapias por paciente el mismo dia
        // (formato F-GDG-020 admite multiples sesiones por dia y especialidad).

        $terapia = DB::transaction(function () use ($validated, $user): Terapia {
            // Cast 'encrypted' del modelo se encarga de cifrar — no usar encrypt() manual.
            $terapia = Terapia::create([
                'paciente_id' => $validated['paciente_id'],
                'profesional_id' => $user->id,
                'objetivo_id' => $validated['objetivo_id'],
                'actividad_id' => $validated['actividad_id'],
                'especialidad_id' => $validated['especialidad_id'],
                'firma_electronica' => $validated['firma_electronica'],
                'fecha_hora' => $validated['fecha_hora'] ?? now(),
            ]);

            foreach ($validated['resultados'] as $resultado) {
                ResultadoTerapia::create([
                    'terapia_id' => $terapia->id,
                    'respuesta_id' => $resultado['respuesta_id'],
                    'marcado' => $resultado['marcado'],
                    'notas_libres' => $resultado['notas_libres'] ?? null,
                ]);
            }

            return $terapia;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Terapia registrada exitosamente',
            'data' => $terapia->load('resultados'),
        ], 201);
    }
}
