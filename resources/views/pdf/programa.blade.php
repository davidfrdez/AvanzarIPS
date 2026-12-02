<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Programa de rehabilitación</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        h2 { font-size: 12px; margin: 14px 0 4px; border-bottom: 1px solid #999; padding-bottom: 2px; }
        .meta { color: #444; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 3px 4px; vertical-align: top; text-align: left; }
        td.k { width: 24%; color: #444; }
        table.obj td, table.obj th { border: 1px solid #bbb; }
        table.obj th { background: #eee; }
        td.cod { width: 12%; white-space: nowrap; }
        .pie { margin-top: 18px; font-size: 8.5px; color: #555; }
        .alerta { color: #a00; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Programa de rehabilitación</h1>
    <div class="meta">
        Versión {{ $programa->version }} · {{ $programa->estado === 'vigente' ? 'Vigente' : 'Reemplazado' }}
        · Vigente desde {{ $programa->vigente_desde?->format('Y-m-d') }} · Revisión sugerida {{ $programa->revisar_en?->format('Y-m-d') }}
    </div>

    <h2>Paciente</h2>
    <table>
        <tr><td class="k">Nombre</td><td>{{ trim($paciente->nombres.' '.$paciente->apellidos) }}</td>
            <td class="k">Documento</td><td>{{ $paciente->tipo_documento }} {{ $paciente->cedula }}</td></tr>
        <tr><td class="k">Edad</td><td>{{ $paciente->fecha_nacimiento?->age }} años</td>
            <td class="k">Sexo</td><td>{{ $paciente->sexo }}</td></tr>
        <tr><td class="k">EPS</td><td>{{ $paciente->epsCatalogo?->nombre ?? $paciente->eps }}</td>
            <td class="k">Sede</td><td>{{ $paciente->sede?->nombre }}</td></tr>
        @if ($paciente->ingreso)
            <tr><td class="k">Fecha de ingreso</td><td>{{ $paciente->ingreso->fecha_ingreso?->format('Y-m-d') }}</td>
                <td class="k">Fecha de la orden</td><td>{{ $paciente->ingreso->fecha_orden_medica?->format('Y-m-d') ?? 'No registrada' }}</td></tr>
            <tr><td class="k">Diagnóstico (CIE-10)</td><td>{{ $paciente->ingreso->cie10 ? $paciente->ingreso->cie10->codigo.' '.$paciente->ingreso->cie10->descripcion : 'No registrado' }}</td>
                <td class="k">Horas ordenadas</td><td>{{ $paciente->ingreso->horas_ordenadas ?? 'No registradas' }}</td></tr>
        @endif
        @if ($weefim)
            <tr><td class="k">WeeFIM ({{ $weefim->fecha_aplicacion?->format('Y-m-d') }})</td>
                <td colspan="3">Dom. motor {{ $weefim->resultado['dom_motor'] ?? '' }} · Dom. cognitivo {{ $weefim->resultado['dom_cogn'] ?? '' }}
                    · Total {{ $weefim->resultado['total'] ?? '' }} ({{ $weefim->resultado['porcentaje'] ?? '' }} %)</td></tr>
        @endif
    </table>

    <h2>Programa</h2>
    <table>
        <tr><td class="k">Modalidad</td><td>{{ $programa->resumen['modalidad']['nombre'] ?? '' }}</td></tr>
        <tr><td class="k">Canal de aprendizaje</td><td>{{ $programa->resumen['canal']['nombre'] ?? '' }}
            @if (! empty($programa->resumen['canal']['descripcion']))<br><span style="color:#444">{{ $programa->resumen['canal']['descripcion'] }}</span>@endif</td></tr>
        <tr><td class="k">Funcionalidad</td><td>{{ $programa->resumen['funcionalidad']['nombre'] ?? '' }}</td></tr>
        @if ($programa->observaciones)
            <tr><td class="k">Observaciones</td><td>{!! nl2br(e($programa->observaciones)) !!}</td></tr>
        @endif
    </table>

    @foreach ($areas as $area => $objetivos)
        <h2>{{ $area }}</h2>
        <table class="obj">
            <tr><th>Código</th><th>Objetivo</th></tr>
            @foreach ($objetivos as $o)
                <tr><td class="cod">{{ $o->codigo }}</td><td>{{ $o->descripcion }}</td></tr>
            @endforeach
        </table>
    @endforeach

    <h2>Firma</h2>
    <table>
        <tr><td class="k">Profesional</td><td>{{ $programa->sello['nombre'] ?? '' }} · {{ $programa->sello['profesion'] ?? '' }}</td></tr>
        <tr><td class="k">Documento</td><td>{{ $programa->sello['documento'] ?? '' }}</td></tr>
        <tr><td class="k">Fecha y hora</td><td>{{ $programa->firmado_at?->format('Y-m-d H:i:s') }}</td></tr>
    </table>

    <div class="pie">
        Huella del programa firmado (SHA-256): {{ $programa->firma_hash }}
        @unless ($integridad)<br><span class="alerta">La verificación de integridad no coincide con la firma.</span>@endunless
    </div>
</body>
</html>
