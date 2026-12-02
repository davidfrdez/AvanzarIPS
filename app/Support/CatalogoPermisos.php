<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Fuente unica de permisos y de la asignacion base por rol (ver documentation/07-roles-permisos.md).
 * La columna `permisos.vista` guarda la clave del permiso. Los seeders leen este catalogo;
 * despues la asignacion se puede ajustar desde la API/UI de roles.
 *
 * NOTA (etapa 3): el alcance por registro (paciente asignado, sede) se agrega en la etapa 4
 * junto con el modelo clinico nuevo; aqui se controla el acceso por permiso.
 */
final class CatalogoPermisos
{
    /** @var array<string, array{0: string, 1: string}> clave => [nombre, descripcion] */
    public const PERMISOS = [
        // Administracion
        'usuarios.ver' => ['Ver usuarios', 'Ver la lista de usuarios'],
        'usuarios.crear' => ['Crear usuarios', 'Crear nuevos usuarios'],
        'usuarios.editar' => ['Editar usuarios', 'Editar, activar y desactivar usuarios'],
        'usuarios.reset_password' => ['Reset de contraseña', 'Forzar el reseteo de contraseñas de otros usuarios'],
        'roles.ver' => ['Ver roles', 'Ver roles y su matriz de permisos'],
        'roles.gestionar' => ['Gestionar roles', 'Crear roles y cambiar sus permisos'],
        'objetivos.ver' => ['Ver objetivos', 'Consultar el catalogo de objetivos'],
        'objetivos.gestionar' => ['Gestionar objetivos', 'Crear, editar, reordenar y desactivar objetivos de rehabilitacion, areas, canales y funcionalidad (y el arbol heredado)'],
        'especialidades.gestionar' => ['Gestionar especialidades', 'Crear, editar y eliminar especialidades'],
        'auditoria.ver' => ['Ver auditoria', 'Consultar el registro de auditoria'],
        'pacientes.carga_masiva' => ['Carga masiva', 'Importar pacientes y descargar plantillas'],
        'catalogos.gestionar' => ['Gestionar catalogos', 'Crear, editar y desactivar sedes y EPS'],
        'parametros.ver' => ['Ver parametros', 'Consultar los parametros del sistema'],
        'parametros.gestionar' => ['Gestionar parametros', 'Cambiar parametros del sistema (queda en historial)'],
        // Pacientes y agenda
        'pacientes.ver' => ['Ver pacientes', 'Consultar datos de pacientes'],
        'pacientes.buscar' => ['Buscar pacientes', 'Buscar pacientes'],
        'pacientes.crear' => ['Crear pacientes', 'Registrar pacientes'],
        'pacientes.eliminar' => ['Eliminar pacientes', 'Borrado logico de pacientes (no asignado por defecto)'],
        'pacientes.editar' => ['Editar pacientes', 'Actualizar datos administrativos y responsables (queda en auditoria)'],
        'pacientes.todas_sedes' => ['Pacientes de todas las sedes', 'Ver pacientes de cualquier sede; sin este permiso solo se ven los de las sedes asignadas'],
        'ingresos.gestionar' => ['Gestionar ingresos', 'Registrar y actualizar el ingreso administrativo y el checklist de documentos'],
        'episodios.gestionar' => ['Gestionar episodios', 'Abrir episodios por servicio, pausarlos y cerrarlos'],
        'agenda.ver' => ['Ver agenda', 'Ver la agenda de citas'],
        'citas.crear' => ['Crear citas', 'Programar citas'],
        // Clinico
        'terapias.ver' => ['Ver terapias', 'Consultar evoluciones/terapias'],
        'terapias.registrar' => ['Registrar terapia', 'Registrar objetivos, actividades y resultados'],
        'terapias.firmar' => ['Firmar terapia', 'Aplicar firma electronica al registro'],
        'terapias.notas_libres' => ['Notas libres', 'Agregar texto libre en la evolucion'],
        'clinica.ver' => ['Ver formularios clinicos', 'Ver historia de ingreso, consentimientos, ordenes, consultas y escalas'],
        'clinica.registrar' => ['Registrar formularios clinicos', 'Crear formularios clinicos'],
        'hc.ver' => ['Ver historia clinica', 'Leer la HC y sus documentos firmados (cada lectura queda auditada)'],
        'hc.registrar' => ['Registrar en historia clinica', 'Crear y editar borradores de documentos clinicos propios'],
        'hc.firmar' => ['Firmar en historia clinica', 'Firmar documentos clinicos propios y notas de aclaracion'],
        'formatos.gestionar' => ['Gestionar formatos', 'Crear formatos clinicos, versiones y publicarlas'],
        'consentimientos.ver' => ['Ver consentimientos', 'Consultar consentimientos registrados y su PDF (lectura auditada)'],
        'consentimientos.registrar' => ['Registrar consentimientos', 'Capturar la firma del paciente o responsable, registrar "no firma" y revocar'],
        'consentimientos.gestionar' => ['Gestionar plantillas de consentimiento', 'Cargar y publicar versiones del texto entregado por la institucion'],
        // Rehabilitacion (4b)
        'programas.ver' => ['Ver programas', 'Consultar el programa de rehabilitacion del paciente y su PDF (lectura auditada)'],
        'programas.registrar' => ['Registrar programas', 'Escribir, firmar y revisar el programa de rehabilitacion'],
        'autorizaciones.gestionar' => ['Gestionar autorizaciones', 'Registrar, corregir y anular autorizaciones de horas de la EPS'],
        'cronogramas.gestionar' => ['Gestionar cronogramas', 'Crear y regenerar cronogramas mensuales; agregar, cancelar y reprogramar sesiones'],
        'agenda.checkin' => ['Registrar llegada', 'Marcar la llegada (check-in) o la inasistencia de los citados del dia'],
        'agenda.asignar' => ['Asignar agenda', 'Asignar, mover y retirar pacientes del dia a profesional, consultorio y grupo'],
        'evoluciones.ver' => ['Ver evoluciones', 'Consultar evoluciones de sesion y su PDF F-GDG-020 (lectura auditada)'],
        'evoluciones.registrar' => ['Registrar evoluciones', 'Escribir, firmar y anular las evoluciones propias de las sesiones asignadas'],
        'plantillas_evolucion.gestionar' => ['Gestionar plantillas de evolucion', 'Crear y editar los textos con campos por objetivo o area'],
        // Bloque 4c
        'citas_consulta.ver' => ['Ver citas de consulta', 'Ver las citas de consulta externa (el especialista solo las suyas) y los controles'],
        'citas_consulta.gestionar' => ['Gestionar citas de consulta', 'Programar, confirmar, cancelar, reprogramar y marcar inasistencia en consulta externa; descartar controles'],
        'ordenes_programa.registrar' => ['Ordenar programa', 'Crear y anular ordenes de remision a rehabilitacion desde la consulta propia firmada'],
        'reportes.horas' => ['Reporte de horas', 'Horas por paciente y mes y planilla mensual de asistencia por EPS'],
        // Etapa 5 — portal externo
        'portal.usar' => ['Usar el portal', 'Entrar al portal de pacientes y responsables (solo ve los pacientes con acceso vigente)'],
        'portal.gestionar' => ['Gestionar accesos al portal', 'Invitar, reenviar la invitacion y revocar accesos de responsables y pacientes al portal'],
        'pqrs.gestionar' => ['Gestionar PQRS', 'Tramitar, responder y cerrar las PQRS radicadas desde el portal'],
        // Reportes
        'dashboards.ver' => ['Ver dashboards', 'Ver indicadores'],
        'historial.ver' => ['Ver historial consolidado', 'Ver y exportar el historial por paciente'],
        'pdf.aprobar' => ['Aprobar excepciones PDF', 'Aprobar PDF sin horas completas'],
        'pdf.masivo' => ['PDF masivo', 'Descargar lotes de historias'],
        'datos.exportar' => ['Exportar datos', 'Exportar a Excel/CSV'],
    ];

    /** Roles de sistema: no se eliminan ni se renombran. */
    public const ROLES_SISTEMA = [
        'Administrador', 'Medico', 'Coordinador', 'Superadmin',
        'Admision', 'Facturacion', 'Auditor', 'Especialista', 'SuperadminTemporal', 'Portal',
    ];

    /** Rol de los usuarios externos del portal (Etapa 5): no se asigna desde Usuarios, solo por invitacion. */
    public const ROL_PORTAL = 'Portal';

    /** Rol con TODOS los permisos del catalogo (el seeder los sincroniza en cada ejecucion). */
    public const ROL_ACCESO_TOTAL = 'SuperadminTemporal';

    /** @var array<string, list<string>> */
    public const ROLES = [
        // Seguridad y configuracion; sin acceso clinico (separacion de funciones, a validar).
        'Superadmin' => [
            'usuarios.ver', 'usuarios.crear', 'usuarios.editar', 'usuarios.reset_password',
            'roles.ver', 'roles.gestionar', 'especialidades.gestionar',
            'catalogos.gestionar', 'parametros.ver', 'parametros.gestionar',
            'auditoria.ver', 'dashboards.ver',
        ],
        // Operacion administrativa; sin contenido clinico.
        'Administrador' => [
            'usuarios.ver', 'usuarios.crear', 'usuarios.editar', 'usuarios.reset_password',
            'roles.ver', 'objetivos.ver', 'objetivos.gestionar', 'especialidades.gestionar',
            'pacientes.ver', 'pacientes.carga_masiva', 'dashboards.ver', 'datos.exportar',
            'catalogos.gestionar', 'parametros.ver', 'formatos.gestionar', 'consentimientos.gestionar',
            'programas.ver', 'plantillas_evolucion.gestionar',
        ],
        'Admision' => [
            'pacientes.ver', 'pacientes.buscar', 'pacientes.crear', 'pacientes.editar', 'agenda.ver', 'citas.crear',
            'ingresos.gestionar', 'episodios.gestionar', 'consentimientos.ver', 'consentimientos.registrar',
            'agenda.checkin', 'citas_consulta.ver', 'citas_consulta.gestionar',
            // Etapa 5 (E1): admision invita al responsable o al paciente adulto.
            'portal.gestionar',
        ],
        'Coordinador' => [
            'dashboards.ver', 'historial.ver', 'pdf.aprobar', 'pdf.masivo', 'datos.exportar',
            // objetivos.gestionar: N12 (quien gestiona el catalogo) sigue pendiente; propuesta del plan 4b.
            'pacientes.ver', 'agenda.ver', 'citas.crear', 'objetivos.ver', 'objetivos.gestionar', 'terapias.ver',
            'pacientes.todas_sedes', 'episodios.gestionar', 'consentimientos.ver', 'programas.ver',
            // Propuesta del plan 4b (a validar): la coordinacion arma cronogramas y registra autorizaciones.
            'autorizaciones.gestionar', 'cronogramas.gestionar', 'agenda.checkin', 'agenda.asignar', 'evoluciones.ver',
            // Plan 4c (a validar): ve citas de consulta y horas del mes.
            'citas_consulta.ver', 'reportes.horas',
            // Plan 5 (a validar, A26): la coordinacion tramita las PQRS de su sede.
            'pqrs.gestionar',
        ],
        // "Medico" = profesional de rehabilitacion (nombre conservado por compatibilidad).
        'Medico' => [
            'agenda.ver', 'pacientes.ver', 'pacientes.buscar', 'pacientes.crear',
            'objetivos.ver', 'terapias.ver', 'terapias.registrar', 'terapias.firmar', 'terapias.notas_libres',
            'clinica.ver', 'clinica.registrar', 'hc.ver', 'hc.registrar', 'hc.firmar', 'consentimientos.ver',
            'programas.ver', 'programas.registrar', 'evoluciones.ver', 'evoluciones.registrar', 'plantillas_evolucion.gestionar',
        ],
        'Especialista' => [
            'agenda.ver', 'pacientes.ver', 'pacientes.buscar', 'clinica.ver', 'clinica.registrar',
            'hc.ver', 'hc.registrar', 'hc.firmar', 'consentimientos.ver',
            'citas_consulta.ver', 'ordenes_programa.registrar',
        ],
        'Facturacion' => [
            'pacientes.ver', 'dashboards.ver', 'historial.ver', 'datos.exportar', 'programas.ver',
            'autorizaciones.gestionar', 'reportes.horas',
        ],
        'Auditor' => [
            'auditoria.ver', 'dashboards.ver', 'pacientes.todas_sedes', 'consentimientos.ver', 'programas.ver', 'evoluciones.ver',
        ],
        // Externo: solo su portal. Sin sedes, por lo que los alcances internos no le devuelven nada.
        'Portal' => ['portal.usar'],
    ];
}
