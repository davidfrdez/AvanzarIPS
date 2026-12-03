# Roles y permisos #proyecto

Fuente: `AvanzarIPS/app/Support/CatalogoPermisos.php` y `documentation/07-roles-permisos.md` (sección 7).

| Rol | Resumen |
|---|---|
| Superadmin | Seguridad y configuración, **sin datos clínicos** (decisión 33) |
| Administrador | Usuarios, catálogos, formatos y textos de consentimiento |
| Admision | Pacientes, ingreso, consentimientos, llegada, citas de consulta e **invitaciones al portal** |
| Coordinador | Cronogramas, autorizaciones, asignación, horas del mes y **PQRS** (propuesta) |
| Medico | Profesional de rehabilitación: HC, programa y evoluciones |
| Especialista | Consulta externa: solo sus citas; ordena programa |
| Facturacion | Autorizaciones, horas y planilla |
| Auditor | Auditoría y lectura de consentimientos, programas y evoluciones |
| Portal | Responsable o paciente adulto: solo sus datos ([[M11 Portal externo]]) |
| SuperadminTemporal | Todos los permisos. **Retirar antes de operar** (D19) |
