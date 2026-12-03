# Pendientes técnicos #pendiente

- **D16:** ~~validar en MySQL 8~~ hecho en la Etapa 6 con MySQL 8.4.9 local (decisión 76). Falta probar MariaDB, un servidor real y una réplica con binlog (los triggers pueden pedir `log_bin_trust_function_creators`).
- **D9:** confirmar que ningún entorno tiene datos reales.
- **R-02:** el `.env` versionado y las claves del historial están comprometidos. Hay que rotarlas en el servidor.
- **D19:** retirar la cuenta `SuperadminTemporal`.
- **Configuración:** `APP_TIMEZONE` y HTTPS en cada servidor; `MAIL_MAILER` real para las invitaciones al portal.
- **D15:** las ramas siguen sin push y falta unirlas.
- **D17 (frontend):**
  - `package-lock.json` desincronizado;
  - falta decidir entre `rolldown-vite` y Vite estable (A37);
  - ~~errores de lint que ya existían~~: lint en cero desde la Etapa 6 (decisión 78).
- **Hallazgos de la Etapa 6:** ~~`ForgotPassword` no muestra los errores por campo (A35)~~ corregido (`dbd4fbe`); rendimiento C1–C4 (A39, A40); botones del encabezado sin función (A34); seeder de desarrollo con datos de apariencia real (A36); `h-screen`/`100vh` en celulares, revisar en un equipo real antes de pasar a `dvh` (A41).
- **Pantallas que faltan:**
  - formatos de HC y textos de consentimiento;
  - roles, parámetros y catálogos;
  - cronograma por lote.
- **A42, validación en inglés:** resuelto en código con `lang/es` (decisión 86, `a824ad0`). Falta poner `APP_LOCALE=es` en el `.env` de cada entorno, porque el `.env` versionado dice `en` (R-02).
- **Código heredado:** pantallas con datos simulados (`ReportsPage`, `ClinicalManagement`, `EditPermissionsModal`). Siguen sin ruta y no se borraron.
