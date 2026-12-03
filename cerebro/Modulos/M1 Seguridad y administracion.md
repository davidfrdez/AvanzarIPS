# M1 — Seguridad y administración #modulo

Requisitos ADM-01…09. Etapa: [[Etapa 3 - Fundacion]].

- Login con mensaje genérico, bloqueo por intentos y OTP con hash.
- Cambio de clave obligatorio; cierre por inactividad y por expiración de la sesión.
- Usuarios con sedes y prevención de escalada; roles y permisos.
- Parámetros con historial (`CatalogoParametros`); catálogos de sedes, EPS y tipos de documento.

**Código:**
- `AuthService`, `UserService`, `CatalogoPermisos` y `CatalogoParametros`.
- Middlewares `RequierePermiso` y `TokenDesdeCookie`.

**Pendiente:** no hay pantalla de roles, parámetros ni catálogos. Revisar D18 y D20.
