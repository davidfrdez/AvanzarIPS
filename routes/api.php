<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\ActividadController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\EvolucionController;
use App\Http\Controllers\PlantillaEvolucionController;
use App\Http\Controllers\AutorizacionController;
use App\Http\Controllers\CronogramaController;
use App\Http\Controllers\CargasMasivasController;
use App\Http\Controllers\CatalogoRehabilitacionController;
use App\Http\Controllers\CatalogoSimpleController;
use App\Http\Controllers\Cie10Controller;
use App\Http\Controllers\CitaController;
use App\Http\Controllers\CitaConsultaController;
use App\Http\Controllers\OrdenProgramaController;
use App\Http\Controllers\ParametroController;
use App\Http\Controllers\ConsentimientoLegalController;
use App\Http\Controllers\ConsultaEspecialistaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EscalaWeefimController;
use App\Http\Controllers\EspecialidadController;
use App\Http\Controllers\HistoriaClinicaIngresoController;
use App\Http\Controllers\ObjetivoController;
use App\Http\Controllers\ObjetivoRehabilitacionController;
use App\Http\Controllers\OrdenMedicaController;
use App\Http\Controllers\ConsentimientoController;
use App\Http\Controllers\ConsentimientoPlantillaController;
use App\Http\Controllers\EscalaController;
use App\Http\Controllers\FormatoController;
use App\Http\Controllers\HistoriaClinicaController;
use App\Http\Controllers\IngresoController;
use App\Http\Controllers\PacienteController;
use App\Http\Controllers\PacienteImportController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\PortalAccesoController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PqrsController;
use App\Http\Controllers\ProgramaController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RespuestaController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\TerapiaController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------
// RUTAS PUBLICAS (No requieren token)
// ---------------------------------------------------

// Login con rate limiting (C10) — 5 intentos por minuto
Route::post('auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');

Route::post('/password/forgot', [PasswordResetController::class, 'sendCode'])
    ->middleware('throttle:5,1');
Route::post('/password/validate', [PasswordResetController::class, 'validateCode'])
    ->middleware('throttle:10,1');
Route::post('/password/reset', [PasswordResetController::class, 'resetPassword'])
    ->middleware('throttle:5,1');

// Portal externo (Etapa 5): activacion de la cuenta con el codigo de la invitacion.
Route::post('/portal/activar', [PortalController::class, 'activar'])->middleware('throttle:5,1');

// ---------------------------------------------------
// RUTAS PROTEGIDAS (Requieren token Sanctum)
// Toda ruta protegida declara su permiso con 'permiso:...' (basta uno de los listados).
// RutasProtegidasTest falla si aparece una ruta sin permiso ni excepcion explicita.
// ---------------------------------------------------

// Rutas de sesion: accesibles aun si el usuario debe cambiar su clave.
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/cambiar-password', [AuthController::class, 'cambiarPassword'])
        ->middleware('throttle:5,1');
});

// Resto de la API: exige token valido y que no haya cambio de clave pendiente.
Route::middleware(['auth:sanctum', 'clave.vigente'])->group(function (): void {

    // --- Catalogos de lectura (cualquier usuario autenticado) ---
    Route::get('/especialidades', [UserController::class, 'especialidades']);

    // --- Sedes, EPS, tipos de documento y checklist de ingreso (lectura para formularios; escritura con catalogos.gestionar; nunca se borran) ---
    foreach (['sedes', 'eps', 'tipos-documento', 'documentos-ingreso'] as $catalogo) {
        Route::get("/{$catalogo}", [CatalogoSimpleController::class, 'index'])->defaults('catalogo', $catalogo);
        Route::post("/{$catalogo}", [CatalogoSimpleController::class, 'store'])
            ->defaults('catalogo', $catalogo)->middleware('permiso:catalogos.gestionar');
        Route::put("/{$catalogo}/{id}", [CatalogoSimpleController::class, 'update'])
            ->defaults('catalogo', $catalogo)->middleware('permiso:catalogos.gestionar')->whereNumber('id');
    }

    // --- CIE-10 (busqueda para formularios; la carga es por comando artisan) ---
    Route::get('/cie10', [Cie10Controller::class, 'index']);

    // --- Parametros del sistema ---
    Route::get('/parametros', [ParametroController::class, 'index'])->middleware('permiso:parametros.ver,parametros.gestionar');
    Route::get('/parametros/{clave}/historial', [ParametroController::class, 'historial'])->middleware('permiso:parametros.ver,parametros.gestionar');
    Route::put('/parametros/{clave}', [ParametroController::class, 'update'])->middleware('permiso:parametros.gestionar');

    // --- Roles y permisos ---
    Route::get('/roles', [RolController::class, 'index'])
        ->middleware('permiso:roles.ver,usuarios.ver,usuarios.crear,usuarios.editar');
    Route::get('/permisos', [RolController::class, 'permisos'])->middleware('permiso:roles.ver');
    Route::post('/roles', [RolController::class, 'store'])->middleware('permiso:roles.gestionar');
    Route::put('/roles/{rol}', [RolController::class, 'update'])->middleware('permiso:roles.gestionar');

    // --- Usuarios (Personal y Profesionales) ---
    Route::get('/usuarios', [UserController::class, 'index'])->middleware('permiso:usuarios.ver');
    Route::post('/usuarios', [UserController::class, 'store'])->middleware('permiso:usuarios.crear');
    Route::get('/usuarios/{user}', [UserController::class, 'show'])->middleware('permiso:usuarios.ver');
    Route::put('/usuarios/{user}', [UserController::class, 'update'])->middleware('permiso:usuarios.editar');
    Route::delete('/usuarios/{user}', [UserController::class, 'destroy'])->middleware('permiso:usuarios.editar');
    Route::put('/usuarios/{user}/desactivar', [UserController::class, 'desactivar'])->middleware('permiso:usuarios.editar');
    Route::put('/usuarios/{user}/activar', [UserController::class, 'activar'])->middleware('permiso:usuarios.editar');
    Route::get('/medicos', [UserController::class, 'medicos'])
        ->middleware('permiso:agenda.ver,citas.crear,usuarios.ver');

    // --- Pacientes ---
    // Carga masiva (deben ir ANTES del show con {paciente} para evitar conflicto de ruta).
    Route::get('/pacientes/plantilla-excel', [PacienteImportController::class, 'plantilla'])
        ->middleware('permiso:pacientes.carga_masiva');
    Route::post('/pacientes/importar-excel', [PacienteImportController::class, 'import'])
        ->middleware(['permiso:pacientes.carga_masiva', 'throttle:pesado']);

    Route::get('/pacientes', [PacienteController::class, 'index'])->middleware(['permiso:pacientes.ver,pacientes.buscar', 'audita:pacientes']);
    Route::post('/pacientes', [PacienteController::class, 'store'])->middleware('permiso:pacientes.crear');
    Route::get('/pacientes/{paciente}', [PacienteController::class, 'show'])->middleware(['permiso:pacientes.ver,pacientes.buscar', 'audita:pacientes']);
    Route::put('/pacientes/{paciente}', [PacienteController::class, 'update'])->middleware('permiso:pacientes.editar');
    Route::delete('/pacientes/{paciente}', [PacienteController::class, 'destroy'])->middleware('permiso:pacientes.eliminar');
    Route::post('/pacientes/{paciente}/responsables', [PacienteController::class, 'agregarResponsable'])->middleware('permiso:pacientes.editar');
    Route::put('/pacientes/{paciente}/responsables/{responsable}', [PacienteController::class, 'actualizarResponsable'])->middleware('permiso:pacientes.editar');

    // --- Ingreso administrativo, checklist y episodios (4a.3) ---
    Route::get('/pacientes/{paciente}/ingreso', [IngresoController::class, 'show'])->middleware(['permiso:pacientes.ver', 'audita:ingresos']);
    Route::post('/pacientes/{paciente}/ingreso', [IngresoController::class, 'store'])->middleware('permiso:ingresos.gestionar');
    Route::put('/pacientes/{paciente}/ingreso', [IngresoController::class, 'update'])->middleware('permiso:ingresos.gestionar');
    Route::put('/pacientes/{paciente}/ingreso/documentos/{documento}', [IngresoController::class, 'marcarDocumento'])->middleware('permiso:ingresos.gestionar');
    Route::post('/pacientes/{paciente}/ingreso/documentos/{documento}/adjunto', [IngresoController::class, 'adjuntar'])
        ->middleware(['permiso:ingresos.gestionar', 'throttle:pesado']);
    Route::get('/pacientes/{paciente}/adjuntos/{adjunto}', [IngresoController::class, 'descargarAdjunto'])
        ->middleware(['permiso:pacientes.ver', 'audita:adjuntos']);
    Route::get('/pacientes/{paciente}/episodios', [IngresoController::class, 'episodios'])->middleware(['permiso:pacientes.ver', 'audita:episodios']);
    Route::post('/pacientes/{paciente}/episodios', [IngresoController::class, 'abrirEpisodio'])->middleware('permiso:episodios.gestionar');
    Route::put('/pacientes/{paciente}/episodios/{episodio}', [IngresoController::class, 'cambiarEstadoEpisodio'])->middleware('permiso:episodios.gestionar');

    // --- Historia clinica unica y documentos clinicos (4a.4) ---
    Route::get('/pacientes/{paciente}/historia-clinica', [HistoriaClinicaController::class, 'show'])->middleware(['permiso:hc.ver', 'audita:historia_clinica']);
    Route::post('/pacientes/{paciente}/hc-documentos', [HistoriaClinicaController::class, 'store'])->middleware('permiso:hc.registrar');
    Route::get('/pacientes/{paciente}/hc-documentos/{documento}', [HistoriaClinicaController::class, 'documento'])->middleware(['permiso:hc.ver', 'audita:hc_documentos']);
    Route::put('/pacientes/{paciente}/hc-documentos/{documento}', [HistoriaClinicaController::class, 'update'])->middleware('permiso:hc.registrar');
    Route::post('/pacientes/{paciente}/hc-documentos/{documento}/firmar', [HistoriaClinicaController::class, 'firmar'])
        ->middleware(['permiso:hc.firmar', 'throttle:pesado']);
    Route::post('/pacientes/{paciente}/hc-documentos/{documento}/aclaraciones', [HistoriaClinicaController::class, 'aclarar'])
        ->middleware(['permiso:hc.firmar', 'throttle:pesado']);

    // --- Programa de rehabilitacion por paciente (4b.3) ---
    Route::get('/pacientes/{paciente}/programas', [ProgramaController::class, 'index'])->middleware(['permiso:programas.ver', 'audita:programas']);
    Route::get('/pacientes/{paciente}/programas/{programa}', [ProgramaController::class, 'show'])->middleware(['permiso:programas.ver', 'audita:programas']);
    Route::get('/pacientes/{paciente}/programas/{programa}/pdf', [ProgramaController::class, 'pdf'])->middleware(['permiso:programas.ver', 'audita:programas']);
    Route::post('/pacientes/{paciente}/programas', [ProgramaController::class, 'store'])->middleware('permiso:programas.registrar');
    Route::put('/pacientes/{paciente}/programas/{programa}', [ProgramaController::class, 'update'])->middleware('permiso:programas.registrar');
    Route::post('/pacientes/{paciente}/programas/{programa}/firmar', [ProgramaController::class, 'firmar'])
        ->middleware(['permiso:programas.registrar', 'throttle:pesado']);

    // --- Autorizaciones de horas y cronograma mensual (4b.4) ---
    Route::get('/pacientes/{paciente}/autorizaciones', [AutorizacionController::class, 'index'])
        ->middleware('permiso:autorizaciones.gestionar,cronogramas.gestionar,agenda.ver');
    Route::post('/pacientes/{paciente}/autorizaciones', [AutorizacionController::class, 'store'])->middleware('permiso:autorizaciones.gestionar');
    Route::put('/pacientes/{paciente}/autorizaciones/{autorizacion}', [AutorizacionController::class, 'update'])->middleware('permiso:autorizaciones.gestionar');
    Route::post('/pacientes/{paciente}/autorizaciones/{autorizacion}/anular', [AutorizacionController::class, 'anular'])->middleware('permiso:autorizaciones.gestionar');

    Route::get('/cronogramas', [CronogramaController::class, 'mes'])->middleware('permiso:cronogramas.gestionar,agenda.ver');
    Route::post('/cronogramas/lote', [CronogramaController::class, 'lote'])->middleware(['permiso:cronogramas.gestionar', 'throttle:pesado']);
    Route::get('/pacientes/{paciente}/cronogramas', [CronogramaController::class, 'index'])
        ->middleware('permiso:cronogramas.gestionar,autorizaciones.gestionar,agenda.ver');
    Route::get('/pacientes/{paciente}/cronogramas/{cronograma}', [CronogramaController::class, 'show'])
        ->middleware('permiso:cronogramas.gestionar,autorizaciones.gestionar,agenda.ver');
    Route::post('/pacientes/{paciente}/cronogramas', [CronogramaController::class, 'store'])->middleware('permiso:cronogramas.gestionar');
    Route::put('/pacientes/{paciente}/cronogramas/{cronograma}', [CronogramaController::class, 'update'])->middleware('permiso:cronogramas.gestionar');
    Route::post('/pacientes/{paciente}/cronogramas/{cronograma}/sesiones', [CronogramaController::class, 'agregarSesion'])->middleware('permiso:cronogramas.gestionar');
    Route::post('/sesiones/{sesion}/cancelar', [CronogramaController::class, 'cancelarSesion'])->middleware('permiso:cronogramas.gestionar');
    Route::post('/sesiones/{sesion}/reprogramar', [CronogramaController::class, 'reprogramarSesion'])->middleware('permiso:cronogramas.gestionar');

    // --- Check-in, asignacion en vivo y agenda (4b.5) ---
    Route::get('/agenda/tablero', [AgendaController::class, 'tablero'])->middleware('permiso:agenda.checkin,agenda.asignar');
    Route::get('/agenda/profesionales', [AgendaController::class, 'profesionales'])->middleware('permiso:agenda.asignar');
    Route::get('/agenda/mia', [AgendaController::class, 'mia'])->middleware('permiso:evoluciones.registrar');
    Route::post('/sesiones/{sesion}/checkin', [AgendaController::class, 'checkin'])->middleware('permiso:agenda.checkin');
    Route::post('/sesiones/{sesion}/no-asistio', [AgendaController::class, 'noAsistio'])->middleware('permiso:agenda.checkin');
    Route::put('/sesiones/{sesion}/asignacion', [AgendaController::class, 'asignar'])->middleware('permiso:agenda.asignar');
    Route::post('/sesiones/{sesion}/retirar', [AgendaController::class, 'retirar'])->middleware('permiso:agenda.asignar');

    // --- Evolucion por sesion y plantillas (4b.6) ---
    Route::get('/pacientes/{paciente}/evoluciones', [EvolucionController::class, 'index'])->middleware(['permiso:evoluciones.ver', 'audita:evoluciones']);
    Route::get('/pacientes/{paciente}/evoluciones/pdf', [EvolucionController::class, 'pdf'])->middleware(['permiso:evoluciones.ver', 'audita:evoluciones', 'throttle:pesado']);
    Route::get('/evoluciones/{evolucion}', [EvolucionController::class, 'show'])->middleware(['permiso:evoluciones.ver', 'audita:evoluciones']);
    Route::post('/sesiones/{sesion}/evoluciones', [EvolucionController::class, 'store'])->middleware('permiso:evoluciones.registrar');
    Route::put('/evoluciones/{evolucion}', [EvolucionController::class, 'update'])->middleware('permiso:evoluciones.registrar');
    Route::post('/evoluciones/{evolucion}/firmar', [EvolucionController::class, 'firmar'])->middleware(['permiso:evoluciones.registrar', 'throttle:pesado']);
    Route::post('/evoluciones/{evolucion}/anular', [EvolucionController::class, 'anular'])->middleware(['permiso:evoluciones.registrar', 'throttle:pesado']);
    Route::get('/plantillas-evolucion', [PlantillaEvolucionController::class, 'index'])->middleware('permiso:evoluciones.registrar,plantillas_evolucion.gestionar');
    Route::post('/plantillas-evolucion', [PlantillaEvolucionController::class, 'store'])->middleware('permiso:plantillas_evolucion.gestionar');
    Route::put('/plantillas-evolucion/{plantilla}', [PlantillaEvolucionController::class, 'update'])->middleware('permiso:plantillas_evolucion.gestionar');

    // --- Consulta externa 4c.1–4c.3: citas, consulta (documento de HC), controles y ordenes de remision ---
    Route::get('/citas-consulta/especialistas', [CitaConsultaController::class, 'especialistas'])->middleware('permiso:citas_consulta.gestionar');
    Route::get('/citas-consulta', [CitaConsultaController::class, 'index'])->middleware('permiso:citas_consulta.ver,citas_consulta.gestionar');
    Route::get('/pacientes/{paciente}/citas-consulta', [CitaConsultaController::class, 'delPaciente'])->middleware('permiso:citas_consulta.ver,citas_consulta.gestionar');
    Route::post('/pacientes/{paciente}/citas-consulta', [CitaConsultaController::class, 'store'])->middleware('permiso:citas_consulta.gestionar');
    Route::post('/citas-consulta/{cita}/confirmar', [CitaConsultaController::class, 'confirmar'])->middleware('permiso:citas_consulta.gestionar');
    Route::post('/citas-consulta/{cita}/cancelar', [CitaConsultaController::class, 'cancelar'])->middleware('permiso:citas_consulta.gestionar');
    Route::post('/citas-consulta/{cita}/no-asistio', [CitaConsultaController::class, 'noAsistio'])->middleware('permiso:citas_consulta.gestionar');
    Route::post('/citas-consulta/{cita}/reprogramar', [CitaConsultaController::class, 'reprogramar'])->middleware('permiso:citas_consulta.gestionar');
    Route::post('/citas-consulta/{cita}/consulta', [CitaConsultaController::class, 'iniciarConsulta'])->middleware('permiso:hc.registrar');
    Route::post('/citas-consulta/{cita}/control', [CitaConsultaController::class, 'sugerirControl'])->middleware('permiso:hc.firmar');
    Route::get('/controles-consulta', [CitaConsultaController::class, 'controles'])->middleware('permiso:citas_consulta.ver,citas_consulta.gestionar');
    Route::post('/controles-consulta/{control}/descartar', [CitaConsultaController::class, 'descartarControl'])->middleware('permiso:citas_consulta.gestionar');
    Route::post('/citas-consulta/{cita}/ordenes-programa', [OrdenProgramaController::class, 'store'])->middleware('permiso:ordenes_programa.registrar');
    Route::get('/ordenes-programa', [OrdenProgramaController::class, 'index'])->middleware(['permiso:episodios.gestionar,ordenes_programa.registrar', 'audita:ordenes_programa']);
    Route::get('/pacientes/{paciente}/ordenes-programa', [OrdenProgramaController::class, 'delPaciente'])->middleware(['permiso:episodios.gestionar,ordenes_programa.registrar', 'audita:ordenes_programa']);
    Route::post('/ordenes-programa/{orden}/atender', [OrdenProgramaController::class, 'atender'])->middleware('permiso:episodios.gestionar');
    Route::post('/ordenes-programa/{orden}/anular', [OrdenProgramaController::class, 'anular'])->middleware('permiso:ordenes_programa.registrar');

    // --- Reportes 4c.4–4c.6: horas por paciente y mes, planilla mensual e indicadores (sin porcentajes, N4) ---
    Route::get('/reportes/horas', [ReporteController::class, 'horas'])->middleware(['permiso:reportes.horas', 'throttle:pesado']);
    Route::get('/reportes/planilla', [ReporteController::class, 'planilla'])->middleware(['permiso:reportes.horas', 'throttle:pesado']);
    Route::get('/reportes/indicadores', [ReporteController::class, 'indicadores'])->middleware(['permiso:dashboards.ver', 'throttle:pesado']);
    Route::get('/reportes/indicadores/excel', [ReporteController::class, 'indicadoresExcel'])->middleware(['permiso:dashboards.ver', 'throttle:pesado']);

    // --- Portal externo (Etapa 5, decision 69): lecturas del acceso vigente y PQRS propias ---
    Route::middleware('permiso:portal.usar')->group(function (): void {
        Route::get('/portal/pacientes', [PortalController::class, 'pacientes']);
        Route::get('/portal/pacientes/{paciente}/citas', [PortalController::class, 'citas'])->whereNumber('paciente');
        Route::get('/portal/pacientes/{paciente}/consentimientos', [PortalController::class, 'consentimientos'])->whereNumber('paciente');
        Route::get('/portal/pacientes/{paciente}/consentimientos/{consentimiento}/pdf', [PortalController::class, 'consentimientoPdf'])
            ->whereNumber(['paciente', 'consentimiento']);
        Route::post('/portal/pacientes/{paciente}/pqrs', [PortalController::class, 'radicarPqrs'])->whereNumber('paciente')->middleware('throttle:10,1');
        Route::get('/portal/pqrs', [PortalController::class, 'misPqrs']);
        Route::get('/portal/pqrs/{pqrs}', [PortalController::class, 'verPqrs']);
    });
    // Accesos al portal desde la ficha del paciente (Admision).
    Route::get('/pacientes/{paciente}/portal-accesos', [PortalAccesoController::class, 'index'])->middleware(['permiso:portal.gestionar', 'audita:portal_accesos']);
    Route::post('/pacientes/{paciente}/portal-accesos', [PortalAccesoController::class, 'store'])->middleware(['permiso:portal.gestionar', 'throttle:pesado']);
    Route::post('/portal-accesos/{acceso}/reenviar', [PortalAccesoController::class, 'reenviar'])->middleware(['permiso:portal.gestionar', 'throttle:pesado']);
    Route::post('/portal-accesos/{acceso}/revocar', [PortalAccesoController::class, 'revocar'])->middleware('permiso:portal.gestionar');
    // Bandeja interna de PQRS.
    Route::get('/pqrs', [PqrsController::class, 'index'])->middleware(['permiso:pqrs.gestionar', 'audita:pqrs']);
    Route::get('/pqrs/{pqrs}', [PqrsController::class, 'show'])->middleware(['permiso:pqrs.gestionar', 'audita:pqrs']);
    Route::post('/pqrs/{pqrs}/tramitar', [PqrsController::class, 'tramitar'])->middleware('permiso:pqrs.gestionar');
    Route::post('/pqrs/{pqrs}/responder', [PqrsController::class, 'responder'])->middleware('permiso:pqrs.gestionar');
    Route::post('/pqrs/{pqrs}/cerrar', [PqrsController::class, 'cerrar'])->middleware('permiso:pqrs.gestionar');

    // --- Escalas (4a.6, WeeFIM) ---
    Route::get('/escalas/weefim/definicion', [EscalaController::class, 'definicion'])->middleware('permiso:hc.ver,hc.registrar');
    Route::get('/pacientes/{paciente}/escalas', [EscalaController::class, 'index'])->middleware(['permiso:hc.ver', 'audita:escalas_aplicadas']);
    Route::get('/pacientes/{paciente}/escalas/{escala}', [EscalaController::class, 'show'])->middleware(['permiso:hc.ver', 'audita:escalas_aplicadas']);
    Route::post('/pacientes/{paciente}/escalas', [EscalaController::class, 'store'])->middleware(['permiso:hc.firmar', 'throttle:pesado']);

    // --- Consentimientos (4a.5) ---
    Route::get('/pacientes/{paciente}/consentimientos', [ConsentimientoController::class, 'index'])->middleware(['permiso:consentimientos.ver', 'audita:consentimientos_firmados']);
    Route::post('/pacientes/{paciente}/consentimientos', [ConsentimientoController::class, 'store'])->middleware(['permiso:consentimientos.registrar', 'throttle:pesado']);
    Route::get('/pacientes/{paciente}/consentimientos/{consentimiento}/pdf', [ConsentimientoController::class, 'pdf'])->middleware(['permiso:consentimientos.ver', 'audita:consentimientos_firmados']);
    Route::post('/pacientes/{paciente}/consentimientos/{consentimiento}/revocar', [ConsentimientoController::class, 'revocar'])->middleware('permiso:consentimientos.registrar');
    Route::get('/consentimiento-plantillas', [ConsentimientoPlantillaController::class, 'index'])->middleware('permiso:consentimientos.ver,consentimientos.gestionar');
    Route::post('/consentimiento-plantillas', [ConsentimientoPlantillaController::class, 'store'])->middleware('permiso:consentimientos.gestionar');
    Route::put('/consentimiento-plantillas/{plantilla}', [ConsentimientoPlantillaController::class, 'update'])->middleware('permiso:consentimientos.gestionar');
    Route::post('/consentimiento-plantillas/{plantilla}/versiones', [ConsentimientoPlantillaController::class, 'crearVersion'])->middleware('permiso:consentimientos.gestionar');
    Route::put('/consentimiento-plantillas/{plantilla}/versiones/{version}', [ConsentimientoPlantillaController::class, 'actualizarVersion'])->middleware('permiso:consentimientos.gestionar');
    Route::post('/consentimiento-plantillas/{plantilla}/versiones/{version}/publicar', [ConsentimientoPlantillaController::class, 'publicar'])->middleware('permiso:consentimientos.gestionar');
    Route::post('/consentimiento-plantillas/{plantilla}/versiones/{version}/retirar', [ConsentimientoPlantillaController::class, 'retirar'])->middleware('permiso:consentimientos.gestionar');

    // --- Formatos configurables (HC-11) ---
    Route::get('/formatos', [FormatoController::class, 'index'])->middleware('permiso:hc.registrar,formatos.gestionar');
    Route::get('/formatos/{formato}', [FormatoController::class, 'show'])->middleware('permiso:hc.registrar,formatos.gestionar');
    Route::post('/formatos', [FormatoController::class, 'store'])->middleware('permiso:formatos.gestionar');
    Route::put('/formatos/{formato}', [FormatoController::class, 'update'])->middleware('permiso:formatos.gestionar');
    Route::post('/formatos/{formato}/versiones', [FormatoController::class, 'crearVersion'])->middleware('permiso:formatos.gestionar');
    Route::put('/formatos/{formato}/versiones/{version}', [FormatoController::class, 'actualizarVersion'])->middleware('permiso:formatos.gestionar');
    Route::post('/formatos/{formato}/versiones/{version}/publicar', [FormatoController::class, 'publicar'])->middleware('permiso:formatos.gestionar');
    Route::post('/formatos/{formato}/versiones/{version}/retirar', [FormatoController::class, 'retirar'])->middleware('permiso:formatos.gestionar');

    // --- Citas ---
    Route::get('/citas', [CitaController::class, 'index'])->middleware('permiso:agenda.ver');
    Route::post('/citas', [CitaController::class, 'store'])->middleware('permiso:citas.crear');
    Route::post('/citas/batch', [CitaController::class, 'storeBatch'])->middleware('permiso:citas.crear');

    // --- Especialidades (CRUD admin) ---
    Route::middleware('permiso:especialidades.gestionar')->group(function (): void {
        Route::post('/especialidades', [EspecialidadController::class, 'store']);
        Route::get('/especialidades/{especialidad}', [EspecialidadController::class, 'show']);
        Route::put('/especialidades/{especialidad}', [EspecialidadController::class, 'update']);
        Route::delete('/especialidades/{especialidad}', [EspecialidadController::class, 'destroy']);
    });

    // --- Arbol Clinico (FE-2 — M2) ---
    Route::apiResource('objetivos', ObjetivoController::class)->only(['index', 'show'])
        ->middleware('permiso:objetivos.ver,objetivos.gestionar');
    Route::apiResource('objetivos', ObjetivoController::class)->only(['store', 'update', 'destroy'])
        ->middleware('permiso:objetivos.gestionar');
    Route::apiResource('actividades', ActividadController::class)
        ->only(['store', 'update', 'destroy'])
        ->parameters(['actividades' => 'actividad'])
        ->middleware('permiso:objetivos.gestionar');
    Route::apiResource('respuestas', RespuestaController::class)
        ->only(['store', 'update', 'destroy'])
        ->middleware('permiso:objetivos.gestionar');

    // --- Rehabilitacion 4b.1: catalogos (lectura para formularios; nunca se borran) ---
    foreach ([
        'areas-intervencion' => 'objetivos.gestionar',
        'canales-aprendizaje' => 'objetivos.gestionar',
        'niveles-funcionalidad' => 'objetivos.gestionar',
        'modalidades-horas' => 'catalogos.gestionar',
        'consultorios' => 'catalogos.gestionar',
    ] as $catalogo => $permiso) {
        Route::get("/{$catalogo}", [CatalogoRehabilitacionController::class, 'index'])->defaults('catalogo', $catalogo);
        Route::post("/{$catalogo}", [CatalogoRehabilitacionController::class, 'store'])
            ->defaults('catalogo', $catalogo)->middleware("permiso:{$permiso}");
        Route::put("/{$catalogo}/{id}", [CatalogoRehabilitacionController::class, 'update'])
            ->defaults('catalogo', $catalogo)->middleware("permiso:{$permiso}")->whereNumber('id');
    }
    Route::get('/objetivos-rehabilitacion', [ObjetivoRehabilitacionController::class, 'index'])
        ->middleware('permiso:objetivos.ver,objetivos.gestionar');
    Route::post('/objetivos-rehabilitacion', [ObjetivoRehabilitacionController::class, 'store'])
        ->middleware('permiso:objetivos.gestionar');
    Route::put('/objetivos-rehabilitacion/{objetivo}', [ObjetivoRehabilitacionController::class, 'update'])
        ->middleware('permiso:objetivos.gestionar')->whereNumber('objetivo');

    // --- Terapias ---
    Route::get('/terapias', [TerapiaController::class, 'index'])->middleware(['permiso:terapias.ver', 'audita:terapias']);
    Route::post('/terapias', [TerapiaController::class, 'store'])->middleware('permiso:terapias.registrar');

    // --- Formularios Clinicos Complementarios ---
    foreach ([
        'historias-ingreso' => HistoriaClinicaIngresoController::class,
        'consentimientos' => ConsentimientoLegalController::class,
        'ordenes-medicas' => OrdenMedicaController::class,
        'consultas-especialistas' => ConsultaEspecialistaController::class,
        'escalas-weefim' => EscalaWeefimController::class,
    ] as $ruta => $controlador) {
        Route::get("/{$ruta}", [$controlador, 'index'])->middleware(['permiso:clinica.ver', "audita:{$ruta}"]);
        Route::post("/{$ruta}", [$controlador, 'store'])->middleware('permiso:clinica.registrar');
    }

    // --- Reporteria y Dashboard ---
    // Cualquier usuario autenticado; el controlador solo incluye los bloques de los modulos que el usuario puede ver.
    Route::get('/dashboard/metrics', [DashboardController::class, 'metrics']);
    Route::get('/auditoria', [AuditoriaController::class, 'index'])->middleware(['permiso:auditoria.ver', 'audita:auditoria_cambios']);

    // --- Exportacion ---
    Route::get('/pacientes/{id}/exportar-historia', [PdfController::class, 'descargarHistoria'])
        ->middleware(['permiso:historial.ver', 'throttle:pesado', 'audita:historial_pdf']);

    // --- Cargas masivas (catalogo + plantillas ejemplo) ---
    Route::get('/cargas-masivas', [CargasMasivasController::class, 'index'])->middleware('permiso:pacientes.carga_masiva');
    Route::get('/cargas-masivas/citas/plantilla', [CargasMasivasController::class, 'plantillaCitas'])->middleware('permiso:citas.crear');
    Route::get('/cargas-masivas/usuarios/plantilla', [CargasMasivasController::class, 'plantillaUsuarios'])->middleware('permiso:usuarios.crear');
});
