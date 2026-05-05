# Roadmap servidor / infraestructura — Avanzar IPS API

> Tareas que **no son código de la aplicación**: configuración de servidor, despliegue, certificados, backups, drivers de cola, almacenamiento, dominios. Para tareas de código de la API ver `ReadmeTareas.md`.

---

## Contexto

API en **Hostinger** (PHP 8.4 / MySQL). Antes de exponer a internet con datos reales de pacientes en Colombia hay que cerrar todo este checklist por **Ley 2015** (HCE trazable) y **Ley 1581** (datos personales).

---

## 🔴 Pre-producción — bloqueante

### I1 — Variables de entorno de producción

Crear/ajustar `.env` en el servidor con:

| Variable | Valor producción |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | dominio real con `https://` |
| `LOG_LEVEL` | `warning` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SANCTUM_STATEFUL_DOMAINS` | dominio real del frontend |
| `DB_*` | credenciales de la BD productiva (NO la de desarrollo) |
| `MAIL_*` | proveedor real (SMTP de Hostinger u otro) |

> Nunca commitear `.env`. Mantener un `.env.example` actualizado con las claves nuevas.

### I2 — CORS restringido a dominios FE

- Crear/ajustar `config/cors.php` — `allowed_origins` debe ser **lista cerrada** con los dominios del frontend (no `*`).
- Verificar que `supports_credentials = true` para Sanctum.

### I3 — SSL/TLS obligatorio (HTTPS-only)

- Activar certificado en Hostinger (Let's Encrypt incluido o certificado propio).
- Forzar redirección 301 de `http://` a `https://` a nivel de servidor (`.htaccess` o panel).
- Probar con `https://www.ssllabs.com/ssltest/` — objetivo grado A.

### I4 — Backup automatizado de la BD

- **Frecuencia:** diaria, idealmente con copia incremental cada hora.
- **Retención:** definir con cliente. Sugerencia: 30 días en hot + dump mensual a almacenamiento off-site.
- **Off-site:** evitar que el backup viva en el mismo servidor de la BD. Opciones: Hostinger Cloud, S3, Backblaze.
- **Probar restauración** al menos una vez antes de salir a producción.

### I5 — Driver de cola + worker permanente

- Decidir driver (ver Decisión #1).
- Configurar `php artisan queue:work` como servicio supervisado:
  - **Hostinger:** cron job cada minuto que ejecute `php artisan schedule:run`, y `queue:work --tries=3 --max-time=3600` reiniciado por crontab.
  - **VPS / Forge:** `supervisor` con autostart + autorestart.
- Sin esto, los Mailables (`M5`) y los Job batch de PDFs (`M3`) no funcionan en producción.

### I6 — Storage de PDFs masivos

- Decidir destino (ver Decisión #2). El uploads/exports actual va a `storage/app/`.
- Si se queda local: configurar tarea de limpieza (cron) para borrar exports >7 días.
- Si va a S3 / Spaces: configurar disk en `config/filesystems.php` y mover lógica de `Storage::disk('exports')`.

---

## 🟠 Operativa continua

### O1 — Política de retención de auditoría (Ley 2015)

- Ley 2015 sugiere **mínimo 15 años** para HCE.
- La tabla `auditoria_cambios` crecerá de forma sostenida. Plan:
  - Particionado por año en MySQL (`PARTITION BY RANGE`) cuando supere ~10M filas.
  - Archivado off-site del particionado más viejo cada año.
- Confirmar con cliente la política exacta antes de salir a producción.

### O2 — Monitoreo y alertas

- **Logs:** rotar `storage/logs/laravel.log` (configurado en `config/logging.php` con driver `daily` + retención).
- **Errores:** integrar Sentry o Bugsnag para que el equipo se entere de excepciones en producción.
- **Uptime:** monitor externo (UptimeRobot, BetterUptime) golpeando `GET /api/health` cada 5 min.
- **Disco:** alerta si `storage/` o el volumen de la BD pasan 80%.

### O3 — Cron jobs operacionales

| Cron | Frecuencia | Qué hace |
|---|---|---|
| `php artisan schedule:run` | cada minuto | despacha jobs programados de Laravel |
| Limpieza de exports | diario 03:00 | borra ZIPs y PDFs temporales >7 días |
| Recordatorios de citas | diario 06:00 | envía email/SMS 24h antes |
| Resumen de auditoría | mensual | exporta CSV del mes a almacenamiento off-site |

---

## 📌 Decisiones pendientes (servidor)

1. **Driver de cola en producción** — `database` (más simple, sin servicios extra) vs. `Redis` (mejor performance, requiere servicio adicional) vs. `SQS` (managed, paga por uso).
2. **Storage de PDFs masivos** — `local` (storage/app, simple), `S3 / Spaces` (escalable, requiere bucket + IAM), `NFS compartido` (si en algún momento hay >1 nodo).
3. **Retención backups** — cuántos días en caliente, frecuencia del dump off-site, dónde vive la copia.
4. **Política de retención de auditoría** — confirmar 15 años (Ley 2015) o más con el cliente; estrategia de archivado.
5. **Proveedor SMTP** — usar el de Hostinger o uno transaccional (Mailgun, Postmark, SES) — depende del volumen mensual esperado.

---

## 📝 Notas

- **Cualquier cambio en variables de entorno** requiere reiniciar workers de cola (`php artisan queue:restart`) y limpiar cache (`php artisan config:cache`).
- **Antes de cada deploy:** correr migraciones (`php artisan migrate --force`), regenerar cache (`config:cache`, `route:cache`, `view:cache`), reiniciar workers.
- **Nunca** subir `.env` real al repo. Usar `.env.example` como referencia.
- **Datos sensibles a respaldar:** BD + `storage/app/` (firmas, PDFs generados, exports).
