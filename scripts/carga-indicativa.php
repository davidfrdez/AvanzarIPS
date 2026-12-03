<?php

declare(strict_types=1);

/**
 * Medicion INDICATIVA de carga del backend (Etapa 6). Sin dependencias nuevas y SOLO con datos ficticios.
 *
 * Que hace:
 *  1. Arranca Laravel (kernel de consola) y se niega a correr si APP_ENV es "production" o si el nombre de la base
 *     no termina en "_carga" (protege datos reales: el paso 2 borra la base completa).
 *  2. migrate:fresh --force + seeders base (roles, permisos, catalogos, formatos, objetivos). No corre los seeders
 *     de Super Admin (credenciales por entorno), ni el paciente / citas de ejemplo.
 *  3. Genera datos ficticios en bloque (DB::table()->insert por lotes): sedes, consultorios, EPS, profesionales,
 *     pacientes con ingreso + episodio de rehabilitacion + programa vigente, autorizaciones y cronogramas por mes,
 *     sesiones, asignaciones, evoluciones FIRMADAS (con firma_hash valido) y citas de consulta externa.
 *  4. Mide en el mismo proceso, a traves del kernel HTTP y con un token Sanctum real de un usuario Coordinador,
 *     los endpoints pesados: 1 calentamiento + N repeticiones cada uno.
 *  5. Imprime una tabla (y opcionalmente la escribe en Markdown con --salida=ruta.md).
 *
 * Uso (PowerShell, desde AvanzarIPS):
 *   $env:APP_ENV='local'; $env:DB_CONNECTION='mysql'; $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'
 *   $env:DB_DATABASE='avanzar_carga'; $env:DB_USERNAME='root'; $env:DB_PASSWORD=''; $env:MAIL_MAILER='array'
 *   php scripts/carga-indicativa.php --pacientes=2000 --meses=1 --repeticiones=20 --salida=storage/carga.md
 *
 * Opciones: --pacientes=N (2000) --meses=N (1, meses completos hasta el mes anterior al actual)
 *           --repeticiones=N (20) --repeticiones-planilla-pdf=N (5) --semilla=N (20261203) --salida=ruta.md
 *           --planilla-pdf-eps=N (1): la planilla PDF se mide filtrada por esa EPS (uso real: planilla por EPS).
 *           Con 0 se pide sin filtro; a 2000 pacientes dompdf agota 2 GB de memoria (hallazgo de la Etapa 6).
 *
 * Notas de la medicion:
 *  - Los limitadores 'api' y 'pesado' se reemplazan EN ESTE PROCESO por Limit::none(): de lo contrario la
 *    repeticion 11 del mismo usuario recibiria 429. No se toca codigo ni configuracion versionada.
 *  - La cache se fuerza a 'array' en este proceso para no compartir la cache de archivos del entorno de desarrollo.
 *  - Resultados indicativos: equipo de desarrollo, no representa un servidor real.
 */

use App\Models\Evolucion;
use App\Models\Programa;
use App\Models\User;
use App\Support\HashFirma;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

$raiz = dirname(__DIR__);
require $raiz.'/vendor/autoload.php';
$app = require $raiz.'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

// ---------------------------------------------------------------- opciones
$opciones = ['pacientes' => 2000, 'meses' => 1, 'repeticiones' => 20, 'repeticiones-planilla-pdf' => 5, 'planilla-pdf-eps' => 1, 'semilla' => 20261203, 'salida' => null];
foreach (array_slice($argv, 1) as $arg) {
    if (! preg_match('/^--([a-z-]+)=(.*)$/', $arg, $m) || ! array_key_exists($m[1], $opciones)) {
        fwrite(STDERR, "Opcion no reconocida: {$arg}\n");
        exit(1);
    }
    $opciones[$m[1]] = match ($m[1]) {
        'salida' => $m[2],
        'planilla-pdf-eps' => max(0, (int) $m[2]),
        default => max(1, (int) $m[2]),
    };
}
$nPacientes = $opciones['pacientes'];
$nMeses = min(12, $opciones['meses']);
$reps = $opciones['repeticiones'];
$repsPlanillaPdf = min($reps, $opciones['repeticiones-planilla-pdf']);
$planillaPdfEps = $opciones['planilla-pdf-eps'];
mt_srand($opciones['semilla']);

// ---------------------------------------------------------------- guarda
$conexion = config('database.default');
$baseDatos = (string) config("database.connections.{$conexion}.database");
if (app()->environment('production') || ! str_ends_with($baseDatos, '_carga')) {
    fwrite(STDERR, "RECHAZADO: este script borra y regenera la base completa.\n"
        ."Solo corre con APP_ENV distinto de 'production' y una base cuyo nombre termine en '_carga'.\n"
        .'Actual: APP_ENV='.app()->environment()." - conexion={$conexion} - base={$baseDatos}\n");
    exit(1);
}

config(['cache.default' => 'array']);
DB::connection()->disableQueryLog();

function linea(string $texto): void
{
    echo $texto.PHP_EOL;
}

function crono(float $desde): string
{
    return number_format(microtime(true) - $desde, 1).' s';
}

linea("== Carga indicativa - base {$baseDatos} ({$conexion}) - pacientes={$nPacientes} meses={$nMeses} repeticiones={$reps}");

// ---------------------------------------------------------------- 1. esquema y catalogos base
$t0 = microtime(true);
Artisan::call('migrate:fresh', ['--force' => true]);
foreach ([
    'RolesSeeder', 'EspecialidadesSeeder', 'PermisosSeeder', 'PermisoRolSeeder', 'TiposDocumentoSeeder',
    'DocumentosIngresoSeeder', 'FormatosSeeder', 'ConsentimientoPlantillasSeeder', 'CatalogosRehabilitacionSeeder',
    'ObjetivosSeeder',
] as $seeder) {
    Artisan::call('db:seed', ['--class' => "Database\\Seeders\\{$seeder}", '--force' => true]);
}
linea('Esquema + seeders base: '.crono($t0));

// ---------------------------------------------------------------- 2. datos ficticios
$t1 = microtime(true);
$ahora = CarbonImmutable::now();
$marca = $ahora->toDateTimeString();
$finUltimoMes = $ahora->startOfMonth()->subDay()->endOfDay();
$meses = [];
for ($k = $nMeses - 1; $k >= 0; $k--) {
    $inicio = $finUltimoMes->startOfMonth()->subMonthsNoOverflow($k);
    $meses[] = [$inicio->year, $inicio->month, $inicio];
}
$inicioPeriodo = $meses[0][2];
$finPeriodo = $finUltimoMes;
// Dia del tablero: primer miercoles desde el 15 del ultimo mes; se deja "en vivo" (programada/presente/en curso).
$fechaTablero = $finUltimoMes->startOfMonth()->addDays(14);
while ($fechaTablero->dayOfWeekIso !== 3) {
    $fechaTablero = $fechaTablero->addDay();
}
$fechaTableroTxt = $fechaTablero->toDateString();

$roles = DB::table('roles')->pluck('id', 'nombre');
$areas = DB::table('areas_intervencion')->orderBy('orden')->pluck('id')->all();
$modalidad40 = (int) DB::table('modalidades_horas')->where('horas_mes', 40)->value('id');
$nivelMedia = (int) DB::table('niveles_funcionalidad')->where('nombre', 'MEDIA')->value('id');
$especialidadId = DB::table('especialidades')->orderBy('id')->value('id');
$duracion = 45;

/** Buffers en orden de llaves foraneas; se vacian todos juntos y en este orden. */
$buf = [];
foreach (['sedes', 'consultorios', 'eps', 'usuarios', 'usuario_sedes', 'canales_aprendizaje', 'objetivos_rehabilitacion',
    'pacientes', 'ingresos', 'episodios', 'programas', 'programa_objetivos', 'cronogramas', 'autorizaciones', 'sesiones',
    'asignaciones', 'evoluciones', 'evolucion_objetivos', 'citas_consulta'] as $tabla) {
    $buf[$tabla] = [];
}
$conteo = array_fill_keys(array_keys($buf), 0);
$vaciar = function (bool $forzar = false) use (&$buf, &$conteo): void {
    $total = array_sum(array_map('count', $buf));
    if (! $forzar && $total < 8000) {
        return;
    }
    DB::transaction(function () use (&$buf, &$conteo): void {
        foreach ($buf as $tabla => $filas) {
            foreach (array_chunk($filas, 800) as $lote) {
                DB::table($tabla)->insert($lote);
            }
            $conteo[$tabla] += count($filas);
            $buf[$tabla] = [];
        }
    });
};

// Sedes, consultorios y EPS ficticias.
$nSedes = 3;
for ($s = 1; $s <= $nSedes; $s++) {
    $buf['sedes'][] = ['id' => $s, 'nombre' => "Sede Carga {$s}", 'codigo' => "SC{$s}", 'activo' => true, 'created_at' => $marca, 'updated_at' => $marca];
}
$consultoriosPorSede = [];
$idc = 0;
for ($s = 1; $s <= $nSedes; $s++) {
    for ($c = 1; $c <= 4; $c++) {
        $buf['consultorios'][] = ['id' => ++$idc, 'sede_id' => $s, 'nombre' => "Consultorio Carga {$s}-{$c}", 'capacidad_maxima' => 6, 'activo' => true, 'created_at' => $marca, 'updated_at' => $marca];
        $consultoriosPorSede[$s][] = $idc;
    }
}
$nEps = 4;
for ($e = 1; $e <= $nEps; $e++) {
    $buf['eps'][] = ['id' => $e, 'nombre' => "EPS Ficticia Carga {$e}", 'codigo' => "EPSC{$e}", 'activo' => true, 'created_at' => $marca, 'updated_at' => $marca];
}

// Usuarios ficticios: una sola clave aleatoria (no se imprime) para todos; nadie la necesita: se usa un token.
$hashClave = Hash::make(Str::password(32));
$idu = 0;
$usuarios = [];
$nuevoUsuario = function (string $rol, string $nombre, array $sedes) use (&$buf, &$idu, &$usuarios, $roles, $hashClave, $marca): int {
    $id = ++$idu;
    $buf['usuarios'][] = [
        'id' => $id, 'nombre' => $nombre, 'rol_id' => $roles[$rol], 'correo' => sprintf('carga.%s.%04d@example.invalid', strtolower($rol), $id),
        'password' => $hashClave, 'esta_activo' => true, 'documento_identidad' => sprintf('98%08d', 90000000 + $id),
        'profesion' => $rol === 'Especialista' ? 'Especialista ficticio' : 'Terapeuta ficticio', 'created_at' => $marca, 'updated_at' => $marca,
    ];
    foreach ($sedes as $s) {
        $buf['usuario_sedes'][] = ['usuario_id' => $id, 'sede_id' => $s];
    }
    $usuarios[$id] = ['nombre' => $nombre, 'rol' => $rol, 'documento' => sprintf('98%08d', 90000000 + $id), 'profesion' => $rol === 'Especialista' ? 'Especialista ficticio' : 'Terapeuta ficticio'];

    return $id;
};
$coordinadorId = $nuevoUsuario('Coordinador', 'Coordinador Carga 0001', range(1, $nSedes));
$nuevoUsuario('Admision', 'Admision Carga 0001', range(1, $nSedes));
$nProfesionales = max(6, (int) ceil($nPacientes / 20));
$profesPorSede = [];
for ($p = 1; $p <= $nProfesionales; $p++) {
    $sede = ($p - 1) % $nSedes + 1;
    $profesPorSede[$sede][] = $nuevoUsuario('Medico', sprintf('Profesional Carga %04d', $p), [$sede]);
}
$especialistas = [];
for ($p = 1; $p <= 3; $p++) {
    $especialistas[] = $nuevoUsuario('Especialista', sprintf('Especialista Carga %04d', $p), range(1, $nSedes));
}

// Catalogo ficticio de objetivos: 6 por area.
$buf['canales_aprendizaje'][] = ['id' => 1, 'nombre' => 'CANAL CARGA', 'descripcion' => 'Canal ficticio de carga', 'orden' => 10, 'activo' => true, 'created_at' => $marca, 'updated_at' => $marca];
$objetivosPorArea = [];
$ido = 0;
foreach ($areas as $ia => $areaId) {
    for ($n = 1; $n <= 6; $n++) {
        $id = ++$ido;
        $fila = ['id' => $id, 'area_id' => $areaId, 'codigo' => ($ia + 1).".{$n}", 'descripcion' => "Objetivo ficticio de carga {$id}", 'orden' => $n, 'activo' => true, 'created_at' => $marca, 'updated_at' => $marca];
        $buf['objetivos_rehabilitacion'][] = $fila;
        $objetivosPorArea[$areaId][] = $fila;
    }
}
$vaciar(true);

$sello = fn (int $uid, CarbonImmutable $cuando): array => [
    'nombre' => $usuarios[$uid]['nombre'], 'documento' => $usuarios[$uid]['documento'], 'profesion' => $usuarios[$uid]['profesion'],
    'rol' => $usuarios[$uid]['rol'], 'usuario_id' => $uid, 'fecha_hora' => $cuando->toIso8601String(),
];
$canal = ['nombre' => 'CANAL CARGA', 'descripcion' => 'Canal ficticio de carga'];
$resumen = ['modalidad' => ['horas_mes' => 40, 'nombre' => '40 horas/mes'], 'canal' => $canal, 'funcionalidad' => ['nombre' => 'MEDIA']];
$letras = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V'];
$horas = ['07:00:00', '07:45:00', '08:30:00', '09:15:00', '10:00:00', '13:00:00', '13:45:00', '14:30:00'];

$idSesion = $idEvo = $idEvoObj = $idPo = $idCron = $idAut = $idCita = 0;
$idEpisodioCe = $nPacientes;
$episodioCe = [];
$muestraEvoluciones = [];
for ($i = 1; $i <= $nPacientes; $i++) {
    $sede = ($i - 1) % $nSedes + 1;
    $eps = ($i - 1) % $nEps + 1;
    $pesado = $i === 1; // paciente con muchas evoluciones (PDF)
    $conConsulta = $i % 3 === 0;
    $nacimiento = $ahora->subYears(mt_rand(3, 60))->subDays(mt_rand(0, 364));
    $buf['pacientes'][] = [
        'id' => $i, 'tipo_documento' => $nacimiento->diffInYears($ahora) >= 18 ? 'CC' : 'TI', 'cedula' => sprintf('98%08d', $i),
        'documento_provisional' => false, 'nombres' => 'Paciente Carga', 'apellidos' => sprintf('%06d', $i),
        'fecha_nacimiento' => $nacimiento->toDateString(), 'sexo' => $i % 2 ? 'F' : 'M', 'direccion' => 'Direccion ficticia',
        'barrio' => 'Barrio ficticio', 'telefono' => '3000000000', 'correo' => sprintf('paciente.carga.%06d@example.invalid', $i),
        'eps' => "EPS Ficticia Carga {$eps}", 'eps_id' => $eps, 'sede_id' => $sede, 'created_at' => $marca, 'updated_at' => $marca,
    ];
    $abierto = $inicioPeriodo->subDays(mt_rand(0, 40))->setTime(8, 0);
    $buf['ingresos'][] = [
        'id' => $i, 'paciente_id' => $i, 'fecha_ingreso' => $abierto->toDateTimeString(), 'servicio_destino' => $conConsulta ? 'ambos' : 'rehabilitacion',
        'horas_ordenadas' => 40, 'created_by' => $coordinadorId, 'created_at' => $marca, 'updated_at' => $marca,
    ];
    $buf['episodios'][] = [
        'id' => $i, 'paciente_id' => $i, 'ingreso_id' => $i, 'servicio' => 'rehabilitacion', 'estado' => 'activo',
        'abierto_at' => $abierto->toDateTimeString(), 'created_by' => $coordinadorId, 'created_at' => $marca, 'updated_at' => $marca,
    ];

    // Programa vigente: 3 objetivos en cada una de 2 areas.
    $profes = $profesPorSede[$sede];
    $autorPrograma = $profes[array_rand($profes)];
    $misAreas = [$areas[$i % count($areas)], $areas[($i + 2) % count($areas)]];
    sort($misAreas); // Programa::objetivos() ordena por area_id y orden: el hash depende de ese orden
    $poPorArea = [];
    $partesPo = [];
    $orden = 0;
    foreach ($misAreas as $areaId) {
        foreach (array_slice($objetivosPorArea[$areaId], ($i % 2) * 3, 3) as $obj) {
            $po = ['id' => ++$idPo, 'programa_id' => $i, 'area_id' => $areaId, 'objetivo_id' => $obj['id'], 'codigo' => $obj['codigo'], 'descripcion' => $obj['descripcion'], 'orden' => ++$orden, 'created_at' => $marca, 'updated_at' => $marca];
            $buf['programa_objetivos'][] = $po;
            $poPorArea[$areaId][] = $po;
            $partesPo[] = [$areaId, $obj['id'], $obj['codigo'], $obj['descripcion'], $orden];
        }
    }
    $firmaPrograma = $abierto->addDays(3);
    $selloPrograma = $sello($autorPrograma, $firmaPrograma);
    $vigenteDesde = $firmaPrograma->toDateString();
    $revisarEn = $firmaPrograma->addMonthsNoOverflow(6)->toDateString();
    $buf['programas'][] = [
        'id' => $i, 'paciente_id' => $i, 'episodio_id' => $i, 'version' => 1, 'estado' => 'vigente', 'modalidad_id' => $modalidad40,
        'canal_id' => 1, 'nivel_funcionalidad_id' => $nivelMedia, 'autor_id' => $autorPrograma, 'resumen' => json_encode($resumen),
        'vigente_desde' => $vigenteDesde, 'revisar_en' => $revisarEn, 'firmado_at' => $firmaPrograma->toDateTimeString(),
        'sello' => json_encode($selloPrograma),
        'firma_hash' => HashFirma::de([$i, $i, $i, 1, $modalidad40, 1, $nivelMedia, null, $resumen, $vigenteDesde, $revisarEn, $partesPo, $selloPrograma]),
        'created_at' => $marca, 'updated_at' => $marca,
    ];

    // Dias y franjas del cronograma.
    if ($pesado) {
        $dias = [1, 2, 3, 4, 5];
        $porDia = 2;
    } else {
        $dias = (array) array_rand($letras, mt_rand(2, 3));
        $porDia = mt_rand(1, 2);
    }
    $horaInicio = $horas[array_rand($horas)];
    $numeroPorArea = [];
    foreach ($meses as [$anio, $mes, $inicioMes]) {
        $cron = ++$idCron;
        $buf['cronogramas'][] = [
            'id' => $cron, 'paciente_id' => $i, 'episodio_id' => $i, 'anio' => $anio, 'mes' => $mes,
            'dias' => json_encode(array_values(array_map(fn ($d) => $letras[$d], $dias))), 'hora_inicio' => $horaInicio,
            'sesiones_por_dia' => $porDia, 'created_by' => $coordinadorId, 'created_at' => $marca, 'updated_at' => $marca,
        ];
        $buf['autorizaciones'][] = [
            'id' => ++$idAut, 'paciente_id' => $i, 'episodio_id' => $i, 'eps_id' => $eps, 'numero' => sprintf('AUT-CARGA-%06d-%04d%02d', $i, $anio, $mes),
            'horas_autorizadas' => 40, 'cups' => 'CUPS-FICT', 'vigencia_desde' => $inicioMes->toDateString(),
            'vigencia_hasta' => $inicioMes->endOfMonth()->toDateString(), 'estado' => 'activa', 'created_by' => $coordinadorId,
            'created_at' => $marca, 'updated_at' => $marca,
        ];

        for ($dia = $inicioMes; $dia->month === $mes; $dia = $dia->addDay()) {
            if (! in_array($dia->dayOfWeekIso, $dias, true)) {
                continue;
            }
            $enVivo = $dia->toDateString() === $fechaTableroTxt;
            for ($n = 0; $n < $porDia; $n++) {
                $ini = CarbonImmutable::parse($dia->toDateString().' '.$horaInicio)->addMinutes($duracion * $n);
                $fin = $ini->addMinutes($duracion);
                $r = mt_rand(1, 100);
                if ($enVivo) {
                    $estado = $r <= 25 ? 'programada' : ($r <= 55 ? 'presente' : ($r <= 90 ? 'en_curso' : 'no_asistio'));
                } else {
                    $estado = $pesado || $r <= 80 ? 'atendida' : ($r <= 92 ? 'no_asistio' : 'cancelada');
                }
                $sid = ++$idSesion;
                $buf['sesiones'][] = [
                    'id' => $sid, 'cronograma_id' => $cron, 'paciente_id' => $i, 'episodio_id' => $i, 'sede_id' => $sede,
                    'fecha' => $dia->toDateString(), 'hora_inicio' => $ini->format('H:i:s'), 'hora_fin' => $fin->format('H:i:s'),
                    'estado' => $estado, 'motivo' => $estado === 'cancelada' ? 'Motivo ficticio' : null,
                    'llegada_at' => in_array($estado, ['presente', 'en_curso', 'atendida'], true) ? $ini->subMinutes(5)->toDateTimeString() : null,
                    'llegada_por' => in_array($estado, ['presente', 'en_curso', 'atendida'], true) ? $coordinadorId : null,
                    'created_by' => $coordinadorId, 'created_at' => $marca, 'updated_at' => $marca,
                ];
                if (! in_array($estado, ['en_curso', 'atendida'], true)) {
                    continue;
                }
                $profesional = $profes[array_rand($profes)];
                $buf['asignaciones'][] = [
                    'sesion_id' => $sid, 'profesional_id' => $profesional, 'consultorio_id' => $consultoriosPorSede[$sede][array_rand($consultoriosPorSede[$sede])],
                    'grupo' => null, 'asignado_por' => $coordinadorId, 'created_at' => $marca, 'updated_at' => $marca,
                ];
                if ($estado !== 'atendida') {
                    continue;
                }

                // Evolucion firmada con hash calculado como Evolucion::partesFirmadas().
                $eid = ++$idEvo;
                $areaId = $misAreas[$n % 2];
                $numero = $numeroPorArea[$areaId] = ($numeroPorArea[$areaId] ?? 0) + 1;
                $firmado = $fin->subMinutes(5);
                $selloEvo = $sello($profesional, $firmado);
                $observaciones = 'Observacion ficticia de carga.';
                $partesObj = [];
                foreach ($poPorArea[$areaId] as $k => $po) {
                    $logro = mt_rand(0, 1) ? 'logra' : 'no_logra';
                    $buf['evolucion_objetivos'][] = [
                        'id' => ++$idEvoObj, 'evolucion_id' => $eid, 'programa_objetivo_id' => $po['id'], 'objetivo_id' => $po['objetivo_id'],
                        'codigo' => $po['codigo'], 'descripcion' => $po['descripcion'], 'apoyo' => 'Apoyo verbal (ficticio)',
                        'actividad' => 'Actividad ficticia de carga', 'logro' => $logro, 'orden' => $k + 1, 'created_at' => $marca, 'updated_at' => $marca,
                    ];
                    $partesObj[] = [$po['id'], $po['objetivo_id'], $po['codigo'], $po['descripcion'], 'Apoyo verbal (ficticio)', 'Actividad ficticia de carga', $logro, $k + 1];
                }
                $buf['evoluciones'][] = [
                    'id' => $eid, 'sesion_id' => $sid, 'paciente_id' => $i, 'episodio_id' => $i, 'area_id' => $areaId, 'programa_id' => $i,
                    'numero_sesion' => $numero, 'tipo' => 'individual', 'sin_novedad' => false, 'observaciones' => $observaciones,
                    'estado' => 'firmada', 'autor_id' => $profesional, 'version' => 1, 'firmado_at' => $firmado->toDateTimeString(),
                    'sello' => json_encode($selloEvo),
                    'firma_hash' => HashFirma::de([$eid, $sid, $i, $i, $areaId, $i, $numero, 'individual', false, $observaciones, $partesObj, $selloEvo]),
                    'created_at' => $firmado->toDateTimeString(), 'updated_at' => $firmado->toDateTimeString(),
                ];
                if ($pesado || mt_rand(1, 1000) === 1) {
                    $muestraEvoluciones[] = $eid;
                }
            }
        }

        // Consulta externa: 2 citas por mes para un tercio de los pacientes.
        if ($conConsulta) {
            if ($mes === $meses[0][1] && $anio === $meses[0][0]) {
                $buf['episodios'][] = [
                    'id' => ++$idEpisodioCe, 'paciente_id' => $i, 'ingreso_id' => $i, 'servicio' => 'consulta_externa', 'estado' => 'activo',
                    'abierto_at' => $abierto->toDateTimeString(), 'created_by' => $coordinadorId, 'created_at' => $marca, 'updated_at' => $marca,
                ];
                $episodioCe[$i] = $idEpisodioCe;
            }
            foreach ([mt_rand(1, 13), mt_rand(14, 27)] as $d) {
                $fecha = $inicioMes->addDays($d);
                $ini = CarbonImmutable::parse($fecha->toDateString().' 08:00')->addMinutes(20 * mt_rand(0, 12));
                $r = mt_rand(1, 100);
                $buf['citas_consulta'][] = [
                    'id' => ++$idCita, 'paciente_id' => $i, 'episodio_id' => $episodioCe[$i], 'sede_id' => $sede,
                    'especialista_id' => $especialistas[array_rand($especialistas)], 'especialidad_id' => $especialidadId,
                    'fecha' => $fecha->toDateString(), 'hora_inicio' => $ini->format('H:i:s'), 'hora_fin' => $ini->addMinutes(20)->format('H:i:s'),
                    'motivo' => 'Control ficticio', 'estado' => $r <= 75 ? 'atendida' : ($r <= 90 ? 'no_asistio' : 'cancelada'),
                    'created_by' => $coordinadorId, 'created_at' => $marca, 'updated_at' => $marca,
                ];
            }
        }
    }
    $vaciar();
}
$vaciar(true);
$tGeneracion = crono($t1);
linea("Datos ficticios generados: {$tGeneracion}");

// Verificacion de integridad: muestra de evoluciones (todas las del paciente pesado) y de programas.
$malas = 0;
foreach (Evolucion::whereKey($muestraEvoluciones)->get() as $e) {
    $malas += $e->integridadValida() ? 0 : 1;
}
foreach (Programa::whereKey(range(1, min(20, $nPacientes)))->get() as $p) {
    $malas += $p->integridadValida() ? 0 : 1;
}
if ($malas > 0) {
    fwrite(STDERR, "ERROR: {$malas} registros firmados de la muestra no pasan la verificacion de integridad.\n");
    exit(1);
}
linea('Integridad verificada en '.count($muestraEvoluciones).' evoluciones y '.min(20, $nPacientes).' programas de muestra.');

// ---------------------------------------------------------------- 3. medicion
RateLimiter::for('api', fn () => Limit::none());
RateLimiter::for('pesado', fn () => Limit::none());

$coordinador = User::findOrFail($coordinadorId);
$token = $coordinador->createToken('carga-indicativa')->plainTextToken;
$kernel = $app->make(HttpKernel::class);
$consultas = 0;
DB::listen(function () use (&$consultas): void {
    $consultas++;
});

[$anioRep, $mesRep] = [end($meses)[0], end($meses)[1]];
$periodo = "anio={$anioRep}&mes={$mesRep}";
$rango = 'desde='.$inicioPeriodo->toDateString().'&hasta='.$finPeriodo->toDateString();
$endpoints = [
    ['GET /api/agenda/tablero', "/api/agenda/tablero?fecha={$fechaTableroTxt}", $reps, fn ($j) => count($j['data']['sesiones']).' sesiones'],
    ['GET /api/reportes/horas', "/api/reportes/horas?{$periodo}", $reps, fn ($j) => count($j['data']['filas']).' filas'],
    ['GET /api/reportes/planilla (xlsx)', "/api/reportes/planilla?{$periodo}&formato=xlsx", $reps, null],
    $planillaPdfEps > 0
        ? ["GET /api/reportes/planilla (pdf, eps_id={$planillaPdfEps})", "/api/reportes/planilla?{$periodo}&formato=pdf&eps_id={$planillaPdfEps}", $repsPlanillaPdf,
            fn () => DB::table('pacientes')->where('eps_id', $planillaPdfEps)->count().' filas (pdf)']
        : ['GET /api/reportes/planilla (pdf, todas las EPS)', "/api/reportes/planilla?{$periodo}&formato=pdf", $repsPlanillaPdf, null],
    ['GET /api/pacientes/1/evoluciones/pdf', "/api/pacientes/1/evoluciones/pdf?{$rango}", $reps, null],
    ['GET /api/pacientes', '/api/pacientes', $reps, fn ($j) => count($j['data']).' de '.$j['meta']['total']],
    ['GET /api/pacientes?buscar=carga 0012', '/api/pacientes?buscar='.rawurlencode('carga 0012'), $reps, fn ($j) => count($j['data']).' de '.$j['meta']['total']],
    ['GET /api/pacientes?buscar=98000001', '/api/pacientes?buscar=98000001', $reps, fn ($j) => count($j['data']).' de '.$j['meta']['total']],
];

$llamar = function (string $uri) use ($kernel, $token, &$consultas): array {
    Auth::forgetGuards();
    $consultas = 0;
    gc_collect_cycles();
    memory_reset_peak_usage();
    $base = memory_get_usage();
    $peticion = Request::create($uri, 'GET', [], [], [], ['HTTP_AUTHORIZATION' => "Bearer {$token}", 'HTTP_ACCEPT' => 'application/json']);
    $inicio = hrtime(true);
    $respuesta = $kernel->handle($peticion);
    $ms = (hrtime(true) - $inicio) / 1e6;
    $picoMb = (memory_get_peak_usage() - $base) / 1048576;
    if ($respuesta instanceof BinaryFileResponse) {
        $ruta = $respuesta->getFile()->getPathname();
        $cuerpo = null;
        $bytes = (int) filesize($ruta);
        $tipo = (string) $respuesta->headers->get('content-type');
        @unlink($ruta);
    } else {
        $cuerpo = (string) $respuesta->getContent();
        $bytes = strlen($cuerpo);
        $tipo = (string) $respuesta->headers->get('content-type');
    }
    $kernel->terminate($peticion, $respuesta);

    return [$respuesta->getStatusCode(), $ms, $bytes, $cuerpo, $tipo, $consultas, $picoMb];
};

$resultados = [];
foreach ($endpoints as [$nombre, $uri, $n, $detalle]) {
    [$estado, , $bytes, $cuerpo, $tipo, $nConsultas] = $llamar($uri); // calentamiento
    if ($estado !== 200) {
        fwrite(STDERR, "ERROR: {$nombre} respondio {$estado}: ".substr((string) $cuerpo, 0, 400)."\n");
        exit(1);
    }
    $info = $detalle ? $detalle(json_decode((string) $cuerpo, true)) : explode(';', $tipo)[0];
    $tiempos = [];
    $pico = 0.0;
    for ($k = 0; $k < $n; $k++) {
        [$estado, $ms, $bytes, , , $nConsultas, $picoMb] = $llamar($uri);
        $pico = max($pico, $picoMb);
        if ($estado !== 200) {
            fwrite(STDERR, "ERROR: {$nombre} respondio {$estado} en la repeticion {$k}\n");
            exit(1);
        }
        $tiempos[] = $ms;
    }
    sort($tiempos);
    $resultados[] = [
        'endpoint' => $nombre, 'estado' => $estado, 'bytes' => $bytes, 'n' => $n, 'consultas' => $nConsultas, 'detalle' => $info, 'pico' => $pico,
        'min' => $tiempos[0], 'mediana' => $tiempos[intdiv(count($tiempos) - 1, 2)] / 2 + $tiempos[intdiv(count($tiempos), 2)] / 2,
        'p95' => $tiempos[(int) ceil(0.95 * count($tiempos)) - 1], 'max' => end($tiempos),
    ];
    linea(sprintf('  medido %-40s %d rep.', $nombre, $n));
}

// ---------------------------------------------------------------- 4. informe
$volumen = [
    'Sedes / consultorios' => "{$conteo['sedes']} / {$conteo['consultorios']}",
    'Usuarios (profesionales Medico)' => "{$conteo['usuarios']} ({$nProfesionales})",
    'Pacientes (ingreso + episodio de rehabilitacion + programa vigente)' => $conteo['pacientes'],
    'Episodios (incluye consulta externa)' => $conteo['episodios'],
    'Cronogramas / autorizaciones' => "{$conteo['cronogramas']} / {$conteo['autorizaciones']}",
    'Sesiones' => $conteo['sesiones'],
    'Asignaciones' => $conteo['asignaciones'],
    'Evoluciones firmadas (filas de objetivo)' => "{$conteo['evoluciones']} ({$conteo['evolucion_objetivos']})",
    'Citas de consulta externa' => $conteo['citas_consulta'],
    'Periodo generado' => $inicioPeriodo->toDateString().' a '.$finPeriodo->toDateString(),
    'Dia del tablero ("en vivo")' => $fechaTableroTxt.' ('.DB::table('sesiones')->whereDate('fecha', $fechaTableroTxt)->count().' sesiones)',
    'Evoluciones del paciente 1 (PDF)' => DB::table('evoluciones')->where('paciente_id', 1)->count(),
];
$entorno = [
    'PHP' => PHP_VERSION.' ('.PHP_OS_FAMILY.', '.(PHP_ZTS ? 'ZTS' : 'NTS').', opcache '.(function_exists('opcache_get_status') && @opcache_get_status() ? 'activo' : 'inactivo').')',
    'Base de datos' => DB::connection()->getDriverName().' '.DB::selectOne('select version() as v')->v,
    'Laravel' => app()->version().', APP_ENV='.app()->environment().', APP_DEBUG='.(config('app.debug') ? 'true' : 'false'),
    'Equipo' => 'equipo de desarrollo, no representa un servidor real',
    'Metodo' => 'en proceso via HTTP Kernel, token Sanctum real (rol Coordinador), 1 calentamiento + N repeticiones',
    'Limitadores' => "'api' y 'pesado' reemplazados por Limit::none() solo en este proceso (si no, 429 desde la repeticion 11)",
    'Cache' => "forzada a 'array' en este proceso",
];

$tamano = fn (int $b): string => $b >= 1048576 ? number_format($b / 1048576, 2).' MB' : number_format($b / 1024, 1).' KB';
$filas = array_map(fn ($r) => [
    $r['endpoint'], (string) $r['estado'], $tamano($r['bytes']), (string) $r['detalle'], (string) $r['consultas'], number_format($r['pico'], 1), (string) $r['n'],
    number_format($r['min'], 1), number_format($r['mediana'], 1), number_format($r['p95'], 1), number_format($r['max'], 1),
], $resultados);
$encabezado = ['Endpoint', 'Estado', 'Tamano', 'Contenido', 'Consultas SQL', 'Pico memoria MB', 'N', 'min ms', 'mediana ms', 'p95 ms', 'max ms'];

$anchos = array_map(fn ($c) => max(array_map(fn ($f) => mb_strlen($f[$c]), [$encabezado, ...$filas])), array_keys($encabezado));
$fmt = fn (array $f) => implode(' | ', array_map(fn ($v, $c) => str_pad($v, $anchos[$c] + strlen($v) - mb_strlen($v), ' ', $c >= 4 ? STR_PAD_LEFT : STR_PAD_RIGHT), $f, array_keys($f)));
linea('');
linea('RESULTADOS (indicativos: equipo de desarrollo, no representa un servidor real)');
linea($fmt($encabezado));
linea(implode('-+-', array_map(fn ($a) => str_repeat('-', $a), $anchos)));
foreach ($filas as $f) {
    linea($fmt($f));
}
linea('');
linea('Volumen generado:');
foreach ($volumen as $k => $v) {
    linea("  - {$k}: {$v}");
}
linea('Entorno:');
foreach ($entorno as $k => $v) {
    linea("  - {$k}: {$v}");
}
linea("Tiempo de generacion de datos: {$tGeneracion}");

if ($opciones['salida']) {
    $md = "# Medicion de carga indicativa\n\n> Indicativa: equipo de desarrollo, no representa un servidor real. Datos 100 % ficticios.\n\n"
        .'Fecha: '.$ahora->toDateTimeString()." - Parametros: pacientes={$nPacientes}, meses={$nMeses}, repeticiones={$reps} (planilla PDF: {$repsPlanillaPdf})\n\n"
        .'| '.implode(' | ', $encabezado)." |\n|".implode('|', array_map(fn ($c) => $c >= 4 ? '---:' : '---', array_keys($encabezado)))."|\n";
    foreach ($filas as $f) {
        $md .= '| '.implode(' | ', array_map(fn ($v) => str_replace('|', '\|', $v), $f))." |\n";
    }
    $md .= "\n## Volumen generado\n\n";
    foreach ($volumen as $k => $v) {
        $md .= "- {$k}: {$v}\n";
    }
    $md .= "\n## Entorno\n\n";
    foreach ($entorno as $k => $v) {
        $md .= "- {$k}: {$v}\n";
    }
    $md .= "- Tiempo de generacion de datos: {$tGeneracion}\n";
    file_put_contents($opciones['salida'], $md);
    linea("Markdown escrito en {$opciones['salida']}");
}

exit(0);
