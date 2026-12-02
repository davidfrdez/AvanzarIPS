<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Hoja de evolución</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #111; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        .meta { color: #444; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 3px 4px; vertical-align: top; text-align: left; }
        table.enc td { border: 1px solid #bbb; }
        td.k { width: 14%; color: #444; background: #f4f4f4; }
        table.evo { margin-top: 10px; }
        table.evo td, table.evo th { border: 1px solid #999; }
        table.evo th { background: #eee; }
        .c-fecha { width: 10%; white-space: nowrap; }
        .c-hora { width: 9%; white-space: nowrap; }
        .c-area { width: 13%; }
        .c-num { width: 7%; text-align: center; }
        .firma { color: #444; font-size: 8.5px; margin-top: 3px; }
        .pie { margin-top: 14px; font-size: 8px; color: #555; }
        .alerta { color: #a00; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Hoja de evolución (F-GDG-020)</h1>
    <div class="meta">Periodo {{ $desde }} a {{ $hasta }} · Solo evoluciones firmadas</div>

    <table class="enc">
        <tr><td class="k">Nombre</td><td>{{ trim($paciente->nombres.' '.$paciente->apellidos) }}</td>
            <td class="k">Identificación</td><td>{{ $paciente->tipo_documento }} {{ $paciente->cedula }}</td></tr>
        <tr><td class="k">EPS</td><td>{{ $paciente->epsCatalogo?->nombre ?? $paciente->eps }}</td>
            <td class="k">Edad / sexo</td><td>{{ $paciente->fecha_nacimiento?->age }} años · {{ $paciente->sexo }}</td></tr>
        <tr><td class="k">Tratamiento</td><td>{{ $programa && isset($programa->resumen['modalidad']['horas_mes']) ? $programa->resumen['modalidad']['horas_mes'].' SESIONES MES' : 'Sin programa vigente' }}</td>
            <td class="k">Diagnóstico</td><td>{{ $paciente->ingreso?->cie10 ? $paciente->ingreso->cie10->codigo.' '.$paciente->ingreso->cie10->descripcion : 'No registrado' }}</td></tr>
    </table>

    <table class="evo">
        <tr><th class="c-fecha">FECHA</th><th class="c-hora">HORA</th><th class="c-area">ÁREA</th><th class="c-num">No. SESIÓN</th>
            <th>ATENCIÓN, ACTIVIDAD Y/O PROCEDIMIENTO</th></tr>
        @forelse ($evoluciones as $e)
            <tr>
                <td class="c-fecha">{{ $e->sesion->fecha->format('Y-m-d') }}</td>
                <td class="c-hora">{{ substr($e->sesion->hora_inicio, 0, 5) }}–{{ substr($e->sesion->hora_fin, 0, 5) }}</td>
                <td class="c-area">{{ $e->area->nombre }}</td>
                <td class="c-num">{{ $e->numero_sesion }}</td>
                <td>
                    Atención {{ $e->tipo }}.
                    @foreach ($e->objetivos as $o)
                        <br>{{ $o->codigo }} {{ $o->descripcion }}@if ($o->apoyo) · Apoyo: {{ $o->apoyo }}@endif · Actividad: {{ $o->actividad }} · {{ $o->logro === 'logra' ? 'Logra' : 'No logra' }}.
                    @endforeach
                    @if ($e->sin_novedad)<br>Sin novedad.@endif
                    @if ($e->observaciones)<br>{!! nl2br(e($e->observaciones)) !!}@endif
                    <div class="firma">{{ $e->sello['nombre'] ?? '' }} · {{ $e->sello['profesion'] ?? '' }} · {{ $e->sello['documento'] ?? '' }} · Firmado {{ $e->firmado_at?->format('Y-m-d H:i') }}
                        @unless ($e->integridadValida())<span class="alerta"> · Integridad no coincide</span>@endunless</div>
                </td>
            </tr>
        @empty
            <tr><td colspan="5">Sin evoluciones firmadas en el periodo.</td></tr>
        @endforelse
    </table>

    <div class="pie">Generado {{ now()->format('Y-m-d H:i') }}. Cada fila conserva la firma electrónica de su profesional; las evoluciones anuladas no se imprimen.</div>
</body>
</html>
