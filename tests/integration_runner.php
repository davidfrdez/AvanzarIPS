<?php
/**
 * Integration runner - hits every API endpoint against the local dev server.
 * Usage: php tests/integration_runner.php
 */

declare(strict_types=1);

const BASE = 'http://127.0.0.1:8000/api';

$results = [];
$state = ['token' => null];

function req(string $method, string $path, array $opts = []): array {
    global $state;
    $ch = curl_init(BASE . $path);
    $headers = ['Accept: application/json'];
    $tokenOverride = $opts['token'] ?? null;
    $useToken = $tokenOverride ?? $state['token'];
    if ($useToken && empty($opts['no_auth'])) {
        $headers[] = 'Authorization: Bearer ' . $useToken;
    }
    if (!empty($opts['json'])) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($opts['json']));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADER => true,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $body = substr($raw, $hsize);
    curl_close($ch);
    $json = json_decode($body, true);
    return ['code' => $code, 'body' => $body, 'json' => $json];
}

function record(array &$results, string $name, string $method, string $path, int $expected, array $r, string $note = ''): void {
    $ok = $r['code'] === $expected || ($expected === 200 && in_array($r['code'], [200, 201], true));
    $results[] = compact('name', 'method', 'path', 'expected', 'note') + ['actual' => $r['code'], 'ok' => $ok];
    $icon = $ok ? '[OK]' : '[FAIL]';
    echo str_pad($icon, 7) . str_pad("$method $path", 50) . " expected=$expected got={$r['code']}";
    if (!$ok) echo "  body: " . substr($r['body'], 0, 250);
    if ($note) echo "  ($note)";
    echo "\n";
}

// ========== FASE 1: AUTH ==========
echo "\n=== FASE 1: Auth pública ===\n";
$r = req('POST', '/auth/login', ['no_auth' => true, 'json' => ['correo' => 'admin@gmail.com', 'password' => 'admin1234']]);
record($results, 'Login admin', 'POST', '/auth/login', 200, $r);
$adminToken = $r['json']['data']['token'] ?? null;
$state['token'] = $adminToken;

$r = req('POST', '/auth/login', ['no_auth' => true, 'json' => ['correo' => 'fepiperuiz11@gmail.com', 'password' => 'admin1234']]);
record($results, 'Login medico', 'POST', '/auth/login', 200, $r);
$medicoToken = $r['json']['data']['token'] ?? null;
$medicoUserId = $r['json']['data']['user']['id'] ?? null;

$r = req('GET', '/roles', ['no_auth' => true]);
record($results, 'Roles públicos', 'GET', '/roles', 200, $r);

$r = req('GET', '/especialidades', ['no_auth' => true]);
record($results, 'Especialidades públicas', 'GET', '/especialidades', 200, $r);
$especialidades = [];
foreach (($r['json']['data'] ?? []) as $e) { $especialidades[$e['nombre']] = $e; }

// password forgot - usar correo existente
$r = req('POST', '/password/forgot', ['no_auth' => true, 'json' => ['correo' => 'admin@gmail.com']]);
record($results, 'Password forgot', 'POST', '/password/forgot', 200, $r, 'puede fallar 500 si SMTP no configurado');

// Token inválido
$r = req('GET', '/usuarios', ['token' => 'invalid-token-xxx']);
record($results, 'Token inválido', 'GET', '/usuarios', 401, $r);

// ========== FASE 2: USUARIOS ==========
echo "\n=== FASE 2: Usuarios ===\n";
$r = req('GET', '/usuarios');
record($results, 'Listar usuarios', 'GET', '/usuarios', 200, $r);

$r = req('GET', '/medicos');
record($results, 'Listar médicos', 'GET', '/medicos', 200, $r);
$medicos = $r['json']['data'] ?? $r['json'] ?? [];
$medicoId = is_array($medicos) && count($medicos) > 0 ? ($medicos[0]['id'] ?? null) : $medicoUserId;
echo "  médico id (cita): $medicoId / médico user (terapia): $medicoUserId\n";

// ========== FASE 3: PACIENTES ==========
echo "\n=== FASE 3: Pacientes (Abraham Torres) ===\n";
$abrahamPayload = [
    'tipo_documento' => 'RC',
    'cedula' => '1242690003',
    'nombres' => 'ABRAHAM MATEO',
    'apellidos' => 'TORRES VALENCIA',
    'fecha_nacimiento' => '2021-05-04',
    'sexo' => 'M',
    'direccion' => 'Cra 10 # 20-30',
    'barrio' => 'Centro',
    'telefono' => '3001234567',
    'eps' => 'FAMISANAR',
];
$r = req('POST', '/pacientes', ['json' => $abrahamPayload]);
record($results, 'Crear Abraham', 'POST', '/pacientes', 201, $r);
$abrahamId = $r['json']['data']['id'] ?? null;
echo "  Abraham id: $abrahamId\n";

if ($abrahamId) {
    $r = req('GET', "/pacientes/$abrahamId");
    record($results, 'Get Abraham', 'GET', "/pacientes/$abrahamId", 200, $r);

    $r = req('GET', "/pacientes/$abrahamId/balance-horas");
    record($results, 'Balance horas', 'GET', "/pacientes/$abrahamId/balance-horas", 200, $r);
}

$r = req('GET', '/pacientes?estado=activos');
record($results, 'Listar pacientes activos', 'GET', '/pacientes', 200, $r);

$r = req('POST', '/pacientes', ['json' => ['nombres' => 'X']]);
record($results, 'Crear paciente inválido', 'POST', '/pacientes', 422, $r);

// ========== FASE 4: CITAS ==========
echo "\n=== FASE 4: Citas (futuras, mes actual) ===\n";
// fechas futuras dentro del mes actual para que el balance del mes refleje cupo
$mesActual = date('Y-m');
$diaBase = (int)date('d') + 1;
if ($diaBase > 25) $diaBase = 25; // safety

$citasBatch = [];
$dias = [];
for ($i = 0; $i < 2; $i++) {
    $dias[] = sprintf('%s-%02d', $mesActual, $diaBase + $i);
}
$horas = [13, 14, 15, 16];
foreach ($dias as $d) {
    foreach ($horas as $h) {
        $citasBatch[] = [
            'medico_id' => $medicoId,
            'especialidad_id' => $especialidades['Psicologia']['id'] ?? 5,
            'programada_para' => "$d " . str_pad((string)$h, 2, '0', STR_PAD_LEFT) . ":00:00",
        ];
    }
}
$r = req('POST', '/citas/batch', ['json' => ['paciente_id' => $abrahamId, 'citas' => $citasBatch]]);
record($results, 'Citas batch (8 citas)', 'POST', '/citas/batch', 201, $r);

$r = req('GET', '/citas');
record($results, 'Listar citas', 'GET', '/citas', 200, $r);

// Cita simple a fecha futura distinta
$citaSimpleFecha = sprintf('%s-%02d 09:00:00', $mesActual, min($diaBase + 5, 26));
$r = req('POST', '/citas', ['json' => [
    'paciente_id' => $abrahamId,
    'medico_id' => $medicoId,
    'especialidad_id' => 1,
    'programada_para' => $citaSimpleFecha,
]]);
record($results, 'Crear cita simple', 'POST', '/citas', 201, $r);

// ========== FASE 5: ÁRBOL CLÍNICO ==========
echo "\n=== FASE 5: Objetivos / Actividades / Respuestas ===\n";
$r = req('POST', '/objetivos', ['json' => [
    'nombre' => 'Fortalecer atención sostenida',
    'descripcion' => 'Periodos de 2-3 minutos',
]]);
record($results, 'Crear objetivo', 'POST', '/objetivos', 201, $r);
$objetivoId = $r['json']['data']['id'] ?? null;
echo "  objetivo id: $objetivoId\n";

$r = req('GET', '/objetivos');
record($results, 'Listar objetivos', 'GET', '/objetivos', 200, $r);

$r = req('POST', '/actividades', ['json' => [
    'objetivo_id' => $objetivoId,
    'nombre' => 'Armado de pelota de piezas',
]]);
record($results, 'Crear actividad', 'POST', '/actividades', 201, $r);
$actividadId = $r['json']['data']['id'] ?? null;
echo "  actividad id: $actividadId\n";

$r = req('POST', '/respuestas', ['json' => [
    'actividad_id' => $actividadId,
    'texto_predeterminado' => 'Logra ejecutar la actividad sin novedad',
]]);
record($results, 'Crear respuesta', 'POST', '/respuestas', 201, $r);
$respuestaId = $r['json']['data']['id'] ?? null;
echo "  respuesta id: $respuestaId\n";

// ========== FASE 6: TERAPIAS (necesita rol Medico) ==========
echo "\n=== FASE 6: Terapias (login medico) ===\n";
$psicoId = $especialidades['Psicologia']['id'] ?? 5;
$fonoId  = $especialidades['Fonoaudiología']['id'] ?? 3;
$fisioId = $especialidades['Fisioterapia']['id'] ?? 2;
$toId    = $especialidades['Terapia Ocupacional']['id'] ?? 4;

$dia1 = $dias[0];
$dia2 = $dias[1];
$sesiones = [
    ["$dia1 13:00:00", $psicoId, 'Sesión grupal: fortalecer atención sostenida'],
    ["$dia1 14:00:00", $fonoId,  'Sesión grupal: incorporar palabras de baja complejidad'],
    ["$dia1 15:00:00", $psicoId, 'Sesión grupal: reconocimiento de figuras de autoridad'],
    ["$dia1 16:00:00", $fisioId, 'Sesión grupal: integración de patrones fundamentales'],
    ["$dia2 14:00:00", $toId,    'Estimulación intra y extra oral con texturas'],
    ["$dia2 15:00:00", $psicoId, 'Promover socialización con pares'],
];
$terapiasOK = 0;
foreach ($sesiones as $i => [$fecha, $espId, $desc]) {
    $r = req('POST', '/terapias', ['token' => $medicoToken, 'json' => [
        'paciente_id' => $abrahamId,
        'objetivo_id' => $objetivoId,
        'actividad_id' => $actividadId,
        'especialidad_id' => $espId,
        'firma_electronica' => 'firma-medico-test-' . $i,
        'fecha_hora' => $fecha,
        'resultados' => [
            ['respuesta_id' => $respuestaId, 'marcado' => true, 'notas_libres' => $desc],
        ],
    ]]);
    record($results, "Terapia #" . ($i + 1) . " ($fecha)", 'POST', '/terapias', 201, $r);
    if ($r['code'] === 201) $terapiasOK++;
}
echo "  Terapias creadas: $terapiasOK / 6\n";

// Duplicado en misma franja
$r = req('POST', '/terapias', ['token' => $medicoToken, 'json' => [
    'paciente_id' => $abrahamId,
    'objetivo_id' => $objetivoId,
    'actividad_id' => $actividadId,
    'especialidad_id' => $psicoId,
    'firma_electronica' => 'firma-dup',
    'fecha_hora' => "$dia1 13:30:00",
    'resultados' => [['respuesta_id' => $respuestaId, 'marcado' => true]],
]]);
record($results, 'Duplicado misma franja (debe rechazar)', 'POST', '/terapias', 422, $r);

$r = req('GET', '/terapias');
record($results, 'Listar terapias', 'GET', '/terapias', 200, $r);
$totalTerapias = is_array($r['json']['data'] ?? null) ? count($r['json']['data']) : 0;
echo "  Total terapias en BD: $totalTerapias\n";

// Filtro nuevo: ?paciente_id=X
$r = req('GET', "/terapias?paciente_id=$abrahamId");
$cnt = is_array($r['json']['data'] ?? null) ? count($r['json']['data']) : 0;
record($results, 'Terapias filtradas por paciente', 'GET', "/terapias?paciente_id=$abrahamId", 200, $r, "$cnt terapias del paciente");

// Filtro: ?mine=true (solo del medico autenticado)
$r = req('GET', '/terapias?mine=true', ['token' => $medicoToken]);
$cnt = is_array($r['json']['data'] ?? null) ? count($r['json']['data']) : 0;
record($results, 'Terapias mine=true (medico)', 'GET', '/terapias?mine=true', 200, $r, "$cnt suyas");

$r = req('GET', "/pacientes/$abrahamId/balance-horas");
record($results, 'Balance horas post-terapias', 'GET', '/pacientes/{id}/balance-horas', 200, $r);
echo "  Balance: " . json_encode($r['json']['data'] ?? null) . "\n";

// ========== FASE 7: FORMULARIOS CLÍNICOS ==========
echo "\n=== FASE 7: Formularios clínicos ===\n";
$r = req('POST', '/historias-ingreso', ['json' => [
    'paciente_id' => $abrahamId,
    'motivo_consulta' => 'Trastorno generalizado del desarrollo',
    'enfermedad_actual' => 'Paciente de 4 años con TGD no especificado',
    'anamnesis' => 'Desarrollo motor y cognitivo retrasado',
    'impresion_diagnostica' => 'TGD no especificado',
    'origen_enfermedad' => 'Congénito',
    'plan_tratamiento' => 'Terapias multidisciplinarias',
    'pronostico' => 'Reservado favorable con tratamiento',
]]);
record($results, 'Historia ingreso', 'POST', '/historias-ingreso', 201, $r);

$r = req('GET', '/historias-ingreso');
record($results, 'Listar historias ingreso', 'GET', '/historias-ingreso', 200, $r);

$r = req('POST', '/consentimientos', ['json' => [
    'paciente_id' => $abrahamId,
    'tipo_consentimiento' => 'Tratamiento terapéutico',
    'estado' => 'Firmado',
    'firmado_por_representante' => true,
    'nombre_firmante' => 'Madre del paciente',
    'documento_firmante' => '52000000',
    'fecha_firma' => date('Y-m-d'),
]]);
record($results, 'Consentimiento', 'POST', '/consentimientos', 201, $r);

$r = req('GET', '/consentimientos');
record($results, 'Listar consentimientos', 'GET', '/consentimientos', 200, $r);

$r = req('POST', '/ordenes-medicas', ['json' => [
    'paciente_id' => $abrahamId,
    'descripcion' => 'Continuar terapias semanales en las 4 áreas',
    'fecha_orden' => date('Y-m-d'),
]]);
record($results, 'Orden médica', 'POST', '/ordenes-medicas', 201, $r);

$r = req('GET', '/ordenes-medicas');
record($results, 'Listar órdenes médicas', 'GET', '/ordenes-medicas', 200, $r);

$r = req('POST', '/consultas-especialistas', ['json' => [
    'paciente_id' => $abrahamId,
    'especialidad_id' => $psicoId,
    'motivo_consulta' => 'Evaluación inicial psicológica',
    'diagnostico' => 'TGD',
    'concepto' => 'Apto para terapias grupales',
    'firma_electronica' => 'firma-consulta',
]]);
record($results, 'Consulta especialista', 'POST', '/consultas-especialistas', 201, $r);

$r = req('GET', '/consultas-especialistas');
record($results, 'Listar consultas especialistas', 'GET', '/consultas-especialistas', 200, $r);

$r = req('POST', '/escalas-weefim', ['json' => [
    'paciente_id' => $abrahamId,
    'fecha_evaluacion' => date('Y-m-d'),
    'subtotal_autocuidado' => 30,
    'subtotal_movilidad' => 28,
    'subtotal_cognicion' => 27,
]]);
record($results, 'Escala WEEFIM', 'POST', '/escalas-weefim', 201, $r);

$r = req('GET', '/escalas-weefim');
record($results, 'Listar escalas WEEFIM', 'GET', '/escalas-weefim', 200, $r);

// ========== FASE 8: REPORTERÍA ==========
echo "\n=== FASE 8: Reportería ===\n";
$r = req('GET', '/dashboard/metrics');
record($results, 'Dashboard metrics', 'GET', '/dashboard/metrics', 200, $r);

$r = req('GET', '/auditoria');
record($results, 'Auditoría', 'GET', '/auditoria', 200, $r);

$r = req('GET', "/pacientes/$abrahamId/exportar-historia");
$isPdf = str_starts_with($r['body'], '%PDF-');
record($results, 'Exportar historia PDF', 'GET', "/pacientes/$abrahamId/exportar-historia", 200, $r, $isPdf ? 'PDF válido' : 'NO es PDF');

// ========== FASE 9: CARGAS MASIVAS ==========
echo "\n=== FASE 9: Cargas masivas ===\n";
$r = req('GET', '/cargas-masivas');
record($results, 'Catálogo cargas masivas', 'GET', '/cargas-masivas', 200, $r);

$r = req('GET', '/cargas-masivas/citas/plantilla');
$isXlsx = str_starts_with($r['body'], "PK\x03\x04");
record($results, 'Plantilla citas (xlsx)', 'GET', '/cargas-masivas/citas/plantilla', 200, $r, $isXlsx ? 'xlsx valido' : 'no xlsx');

$r = req('GET', '/cargas-masivas/usuarios/plantilla');
$isXlsx = str_starts_with($r['body'], "PK\x03\x04");
record($results, 'Plantilla usuarios (xlsx)', 'GET', '/cargas-masivas/usuarios/plantilla', 200, $r, $isXlsx ? 'xlsx valido' : 'no xlsx');

$r = req('GET', '/pacientes/plantilla-excel');
$isXlsx = str_starts_with($r['body'], "PK\x03\x04");
record($results, 'Plantilla pacientes (xlsx)', 'GET', '/pacientes/plantilla-excel', 200, $r, $isXlsx ? 'xlsx valido' : 'no xlsx');

// ========== FASE 10: CICLO DE VIDA PACIENTE ==========
echo "\n=== FASE 10: Ciclo de vida paciente ===\n";
if ($abrahamId) {
    $r = req('PUT', "/pacientes/$abrahamId/alta");
    record($results, 'Dar alta', 'PUT', "/pacientes/$abrahamId/alta", 200, $r);

    $r = req('PUT', "/pacientes/$abrahamId/reactivar");
    record($results, 'Reactivar', 'PUT', "/pacientes/$abrahamId/reactivar", 200, $r);

    $r = req('DELETE', "/pacientes/$abrahamId");
    record($results, 'Delete (soft)', 'DELETE', "/pacientes/$abrahamId", 200, $r);
}

// ========== FASE 11: ROL RECEPCIONISTA ==========
echo "\n=== FASE 11: Rol Recepcionista ===\n";
$r = req('POST', '/auth/login', ['no_auth' => true, 'json' => [
    'correo' => 'recepcion@avanzar.test',
    'password' => 'recepcion1234',
]]);
record($results, 'Login recepcionista', 'POST', '/auth/login', 200, $r);
$recToken = $r['json']['data']['token'] ?? null;
$recPerms = $r['json']['data']['user']['permisos'] ?? [];
echo "  permisos recepcionista: " . implode(', ', $recPerms) . "\n";

// PUEDE: listar pacientes
$r = req('GET', '/pacientes', ['token' => $recToken]);
record($results, 'Recepcionista lista pacientes', 'GET', '/pacientes', 200, $r);

// PUEDE: crear paciente
$r = req('POST', '/pacientes', ['token' => $recToken, 'json' => [
    'tipo_documento' => 'CC',
    'cedula' => '9999000001',
    'nombres' => 'Test',
    'apellidos' => 'Recepcion',
    'fecha_nacimiento' => '1990-01-01',
    'sexo' => 'M',
    'direccion' => 'Calle X',
    'barrio' => 'Y',
    'telefono' => '3000000000',
    'eps' => 'Sura',
]]);
record($results, 'Recepcionista crea paciente', 'POST', '/pacientes', 201, $r);

// PUEDE: descargar plantilla excel pacientes
$r = req('GET', '/pacientes/plantilla-excel', ['token' => $recToken]);
record($results, 'Recepcionista plantilla excel', 'GET', '/pacientes/plantilla-excel', 200, $r);

// NO PUEDE: registrar terapia (debe dar 403)
$r = req('POST', '/terapias', ['token' => $recToken, 'json' => [
    'paciente_id' => $abrahamId,
    'objetivo_id' => $objetivoId,
    'actividad_id' => $actividadId,
    'especialidad_id' => $psicoId,
    'firma_electronica' => 'noPuedo',
    'resultados' => [['respuesta_id' => $respuestaId, 'marcado' => true]],
]]);
record($results, 'Recepcionista NO puede terapia', 'POST', '/terapias', 403, $r);

// NO PUEDE: ver auditoría
$r = req('GET', '/auditoria', ['token' => $recToken]);
record($results, 'Recepcionista NO ve auditoria', 'GET', '/auditoria', 403, $r, 'puede tambien ser 200 si controller no chequea');

$r = req('POST', '/auth/logout', ['token' => $recToken]);
record($results, 'Logout recepcionista', 'POST', '/auth/logout', 200, $r);

$r = req('POST', '/auth/logout');
record($results, 'Logout admin', 'POST', '/auth/logout', 200, $r);

$r = req('POST', '/auth/logout', ['token' => $medicoToken]);
record($results, 'Logout medico', 'POST', '/auth/logout', 200, $r);

// ========== RESUMEN ==========
echo "\n\n=== RESUMEN FINAL ===\n";
$ok = count(array_filter($results, fn($r) => $r['ok']));
$total = count($results);
echo "$ok / $total endpoints OK\n\n";

echo "| # | Endpoint | Método | Esperado | Real | OK |\n";
echo "|---|---|---|---|---|---|\n";
foreach ($results as $i => $r) {
    $icon = $r['ok'] ? 'OK' : 'FAIL';
    echo sprintf("| %d | %s | %s | %d | %d | %s |\n",
        $i + 1, $r['name'], $r['method'], $r['expected'], $r['actual'], $icon);
}

echo "\nFAILS:\n";
foreach ($results as $r) {
    if (!$r['ok']) {
        echo "- {$r['method']} {$r['path']} ({$r['expected']}->{$r['actual']}): {$r['name']}\n";
    }
}
