---
tipo: etapa
estado: aprobada
aprobada: 2026-12-02
ramas: etapa3-fundacion (backend), etapa3-frontend (frontend)
---
# Etapa 3 — Fundación y MVP #etapa

**Pasos 3.0–3.10:**
- **Entorno y configuración segura:** `.env.example` sin secretos, CORS y `/docs` solo en local.
- **Autenticación:**
  - mensaje de error genérico y bloqueo por intentos;
  - código OTP con hash, cambio de clave obligatorio, inactividad y expiración.
- **RBAC:** 31 permisos y 9 roles.
- **Usuarios:** sedes y prevención de escalada de privilegios.
- **Configuración:** parámetros con historial; catálogos de sedes y EPS.
- **Auditoría** unificada y comando `auditoria:proteger`.
- **Frontend:** conectado a la API real (cookie y `auth/me`).
- **Dashboard** mínimo y documentación.

**Decisiones:** 17–33 (cookie `avanzar_token` = 31; Superadmin sin cifras clínicas = 33). Ver [[Decisiones clave]].

**Módulos:** [[M1 Seguridad y administracion]], [[M2 Auditoria]], [[M3 Dashboard]].

**Pruebas:** 86 en el backend.

**Commits:** backend `cf6fd7b`, frontend `b1842a8` ([[Registro de commits]]).

Anterior: [[Etapa 2 - Diseno]] · Siguiente: [[Bloque 4a - Pacientes e HC]]
