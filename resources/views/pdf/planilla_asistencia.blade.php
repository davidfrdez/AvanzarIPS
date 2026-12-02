<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Planilla de asistencia</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 7px; color: #111; }
        h1 { font-size: 11px; margin: 0 0 2px; }
        p.sub { margin: 0 0 6px; font-size: 8px; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 1px 2px; text-align: center; }
        th { background: #1f4e78; color: #fff; }
        td.izq { text-align: left; }
        tfoot td { font-weight: bold; background: #eee; }
        p.nota { margin-top: 6px; font-size: 7px; color: #555; }
    </style>
</head>
<body>
    <h1>PLANILLA DE ASISTENCIA — {{ str_pad((string) $d['mes'], 2, '0', STR_PAD_LEFT) }}/{{ $d['anio'] }}</h1>
    <p class="sub">EPS: {{ $eps ?? 'Todas' }} · Pacientes: {{ count($d['filas']) }} · Generada: {{ now()->format('d/m/Y H:i') }}</p>
    <table>
        <thead>
            <tr>
                <th>Tipo ID</th><th>Número</th><th>Nombre</th><th>Edad</th><th>Horas aut.</th><th>Novedad</th><th>CUPS</th>
                @for ($i = 1; $i <= $d['dias_mes']; $i++)<th>{{ $i }}</th>@endfor
                <th>Total</th><th>No. autorizaciones</th><th>Hallazgos de auditoría</th><th>Observaciones IPS</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($d['filas'] as $f)
                @php($porDia = (array) $f['por_dia'])
                <tr>
                    <td>{{ $f['tipo_documento'] }}</td><td>{{ $f['documento'] }}</td><td class="izq">{{ $f['nombre'] }}</td>
                    <td>{{ $f['edad'] }}</td><td>{{ $f['horas_autorizadas'] }}</td><td>{{ $f['novedad'] }}</td>
                    <td>{{ implode(', ', $f['cups']) }}</td>
                    @for ($i = 1; $i <= $d['dias_mes']; $i++)<td>{{ $porDia[$i] ?? '' }}</td>@endfor
                    <td>{{ $f['realizadas'] }}</td><td>{{ implode(', ', $f['autorizaciones']) }}</td><td></td><td></td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="izq">Totales</td><td>{{ $d['totales']['horas_autorizadas'] }}</td><td colspan="{{ 2 + $d['dias_mes'] }}"></td>
                <td>{{ $d['totales']['realizadas'] }}</td><td colspan="3"></td>
            </tr>
        </tfoot>
    </table>
    <p class="nota">{{ $d['regla_horas'] }}. El CUPS es el registrado en cada autorización (regla pendiente, N3). No reemplaza el archivo RIPS/EPS (N2).</p>
</body>
</html>
