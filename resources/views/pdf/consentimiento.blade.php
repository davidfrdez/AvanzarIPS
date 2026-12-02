<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $plantilla }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        h1 { font-size: 15px; margin: 0 0 4px; }
        .meta { color: #444; margin-bottom: 12px; }
        .texto { border: 1px solid #999; padding: 10px; margin: 10px 0; line-height: 1.45; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        td { padding: 3px 4px; vertical-align: top; }
        td.k { width: 32%; color: #444; }
        .firma img { max-height: 90px; border-bottom: 1px solid #333; }
        .pie { margin-top: 18px; font-size: 9px; color: #555; }
    </style>
</head>
<body>
    <h1>{{ $plantilla }}</h1>
    <div class="meta">Versión {{ $version }} del texto · Registro n.º {{ $c->id }}</div>

    <table>
        <tr><td class="k">Paciente</td><td>{{ trim($paciente->nombres.' '.$paciente->apellidos) }}</td></tr>
        <tr><td class="k">Documento</td><td>{{ $paciente->tipo_documento }} {{ $paciente->cedula }}</td></tr>
    </table>

    <div class="texto">{!! nl2br(e($texto)) !!}</div>

    <table>
        <tr><td class="k">Firmante</td><td>{{ $c->firmante_nombre }} ({{ $c->firmante_tipo === 'paciente' ? 'paciente' : 'responsable' }}{{ $c->firmante_parentesco ? ', '.$c->firmante_parentesco : '' }})</td></tr>
        <tr><td class="k">Documento del firmante</td><td>{{ $c->firmante_documento ?? 'No registrado' }}</td></tr>
        <tr><td class="k">Fecha y hora</td><td>{{ $c->registrado_at->format('Y-m-d H:i:s') }}</td></tr>
        <tr><td class="k">Registrado por</td><td>{{ $registrador }}</td></tr>
        @if ($firma)
            <tr><td class="k">Firma</td><td class="firma"><img src="data:image/png;base64,{{ $firma }}" alt="Firma"></td></tr>
        @else
            <tr><td class="k">Resultado</td><td><strong>NO FIRMA</strong> — {{ $c->observacion }}</td></tr>
        @endif
    </table>

    <div class="pie">
        Huella del texto aceptado (SHA-256): {{ $c->texto_hash }}<br>
        Huella del registro (SHA-256): {{ $c->registro_hash }}
    </div>
</body>
</html>
