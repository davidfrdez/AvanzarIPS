# Arquitectura #proyecto

- **API REST** en Laravel con Sanctum. La sesión viaja en la cookie HttpOnly `avanzar_token` (decisión 31). El frontend y la API comparten sitio; CORS se controla con `CORS_ALLOWED_ORIGINS`.
- **Autorización:** permisos `modulo.accion` por rol (`CatalogoPermisos`) y middleware `permiso:a,b`, donde basta con tener uno. Detalle en [[Roles y permisos]].
- **Alcance de datos:**
  - por sede (`AlcancePacientes`, decisión 39);
  - del profesional, solo "a su cargo" (`AlcanceClinico`, decisión 48);
  - en el portal, por accesos activos ([[M11 Portal externo]]).
- **Auditoría** unificada y sin datos personales. Las lecturas clínicas quedan auditadas y `auditoria:proteger` crea triggers que impiden editar lo firmado ([[M2 Auditoria]]).
- **Firma clínica:** contraseña, sello (nombre, documento, profesión, rol y hora) y SHA-256. Lo firmado es inmutable ([[M5 Historia clinica y consentimientos]]).
- **Formatos de HC versionados** con esquema JSON; el frontend arma el formulario a partir del esquema.
- **Zona horaria:** `APP_TIMEZONE`, por defecto `America/Bogota` (decisión 61).
- **Exportaciones:** Excel con `maatwebsite/excel` y PDF con `dompdf`.
- **Base de datos:** SQLite en desarrollo y pruebas. El objetivo es MySQL 8, **sin validar** todavía (D16).
