# Avanzar IPS: guía para levantar el proyecto en local

Esta guía es para un desarrollador que clona las ramas de trabajo y quiere correr la plataforma en su equipo con **datos ficticios**. Está escrita para Windows con PowerShell; al final hay una nota para macOS y Linux.

> **Estado del proyecto:** en desarrollo. El sistema **no** está validado por el cliente, ni certificado, ni listo para producción. Nunca cargue datos reales de pacientes en un equipo de desarrollo.

## 1. Qué hay en cada repositorio

| Repositorio | Rama | Qué es |
|---|---|---|
| [`AvanzarIPS`](https://github.com/davidfrdez/AvanzarIPS) | `validacion-es` | API en Laravel 13 (PHP 8.3, Sanctum). Incluye el **cerebro** del proyecto en `cerebro/` |
| [`Avanzar`](https://github.com/davidfrdez/Avanzar) | `ui-mui` | Frontend en React 19, Vite (rolldown) y TypeScript, con MUI 9 y Tailwind |

El frontend corre en `http://localhost:1000` y la API en `http://localhost:8000`. La sesión viaja en una cookie HttpOnly, así que **use `localhost` en las dos URL** (no mezcle `localhost` con `127.0.0.1`).

## 2. Requisitos

- **Git.**
- **PHP 8.3** con las extensiones `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `zip` y `gd` (y `pdo_mysql` si va a usar MySQL). En Windows: `winget install PHP.PHP.8.3` y habilite las extensiones en `php.ini`.
- **Composer 2.**
- **Node 20 o superior**, con npm.
- **Opcional:** MySQL 8.4 (por defecto se usa SQLite) y [Obsidian](https://obsidian.md) para leer el cerebro.

Compruebe las versiones:

```powershell
php -v; composer -V; node -v; npm -v
```

## 3. Clonar las ramas

Clone los dos repositorios en la misma carpeta:

```powershell
mkdir C:\dev\avanzar; cd C:\dev\avanzar
git clone -b validacion-es https://github.com/davidfrdez/AvanzarIPS.git
git clone -b ui-mui https://github.com/davidfrdez/Avanzar.git
```

## 4. Backend (`AvanzarIPS`)

### 4.1 Dependencias y configuración

```powershell
cd C:\dev\avanzar\AvanzarIPS
composer install
```

El repositorio trae un `.env` versionado heredado con valores que se consideran **comprometidos** (riesgo R-02). **No los use.** Reemplácelo por la plantilla y pida a git que no suba sus cambios locales:

```powershell
Copy-Item .env.example .env -Force
git update-index --skip-worktree .env
php artisan key:generate
```

Revise en `.env` estas variables. La plantilla ya trae casi todas:

| Variable | Valor en local |
|---|---|
| `APP_ENV` | `local` |
| `APP_DEBUG` | `true` (solo en local) |
| `APP_URL` | `http://localhost:8000` |
| `FRONTEND_URL` y `CORS_ALLOWED_ORIGINS` | `http://localhost:1000` |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `es` / `en`: los mensajes de validación salen en español |
| `APP_TIMEZONE` | `America/Bogota` |
| `DB_CONNECTION` | `sqlite`. Sin `DB_DATABASE` se usa `database/database.sqlite` |
| `MAIL_MAILER` | `log`: los correos, incluidos los códigos de recuperación y de invitación al portal, quedan en `storage/logs/laravel.log` |
| `SUPERADMIN_EMAIL`, `SUPERADMIN_PASSWORD` | Opcional. Cuenta Superadmin inicial. La clave debe tener al menos 12 caracteres y un símbolo, y se pide cambiarla al primer ingreso. Use un correo ficticio, por ejemplo `superadmin@example.invalid` |

### 4.2 Base de datos y datos ficticios

```powershell
New-Item database\database.sqlite -ItemType File -Force
php artisan migrate --seed
php scripts/datos-locales.php
```

- **`migrate --seed`** crea las tablas, los roles y permisos, y los catálogos base: tipos de documento, checklist de ingreso, formatos de historia clínica, áreas y modalidades de rehabilitación. También crea el Superadmin si definió las variables `SUPERADMIN_*`.
- **`scripts/datos-locales.php`** crea una sede y una EPS ficticias, y un usuario por rol interno: Administrador, Admisión, Coordinador, Médico, Especialista, Facturación y Auditor. Todos tienen la sede asignada y correo `<rol>.local@example.invalid`.
  - Las claves se generan al azar y **se muestran una sola vez en la consola**. Guárdelas en su equipo.
  - Si vuelve a correr el script, no cambia las claves. Para generarlas de nuevo, use `php scripts/datos-locales.php --reiniciar-claves`.
  - El script se niega a correr si `APP_ENV` no es `local`.

El Superadmin **no ve cifras ni datos clínicos** (decisión 33). Para probar los módulos use los usuarios por rol:

| Para probar | Entre con |
|---|---|
| Alta de pacientes, ingreso, consentimientos, check-in, invitación al portal | Admisión |
| Agenda y asignación, cronogramas, autorizaciones, reportes, PQRS, catálogos de rehabilitación | Coordinador |
| Historia clínica, escalas, programa y evolución (incluida la firma con contraseña) | Médico |
| Consulta externa | Especialista |
| Usuarios, permisos y auditoría | Administrador y Auditor |

### 4.3 Levantar la API

```powershell
php artisan serve --host=localhost --port=8000
```

`http://localhost:8000` responde `{"app":"AvanzarIPS","status":"ok"}`. En local, la documentación OpenAPI en vivo está en `http://localhost:8000/docs`.

### 4.4 Pruebas del backend

```powershell
php artisan test
```

Usa SQLite en memoria y no toca su base local. En esta rama pasan 204 pruebas.

## 5. Frontend (`Avanzar`)

```powershell
cd C:\dev\avanzar\Avanzar
npm install --no-package-lock
```

`package-lock.json` está desincronizado (pendiente A37) y `npm ci` falla. Por eso se instala con `--no-package-lock`, que tampoco modifica el archivo.

El `.env` versionado del frontend apunta a otro servidor. Cree un **`.env.local`**, que git ignora y que tiene prioridad sobre `.env`:

```powershell
Set-Content .env.local "VITE_API_URL_AVANZAR=http://localhost:8000/api/" -Encoding utf8
```

Levante el servidor de desarrollo:

```powershell
npm run dev
```

Abra `http://localhost:1000` e ingrese con uno de los usuarios del paso 4.2.

Comandos útiles:

| Comando | Qué hace |
|---|---|
| `npm test` | Vitest con jsdom (36 pruebas) |
| `npm run lint` | ESLint (debe dar cero) |
| `npx tsc -b --noEmit` | Revisión de tipos |
| `npm run build` | Build de producción en `dist/` |

## 6. El cerebro (Obsidian)

`AvanzarIPS/cerebro/` es la bóveda de Obsidian con la memoria del proyecto: visión y alcance, reglas de trabajo, arquitectura, roles y permisos, notas por etapa y por módulo, decisiones clave, pendientes y registro de commits.

1. En Obsidian elija **Abrir carpeta como bóveda** y seleccione `C:\dev\avanzar\AvanzarIPS\cerebro`.
2. Empiece por **`00 Inicio`**. Las reglas para actualizarlo están en **`Como actualizar el cerebro`**.

El estado de las ventanas de cada persona (`.obsidian/workspace.json`) no se versiona. Algunas notas citan documentos de la carpeta `documentation/` (decisiones, pendientes y planes por etapa). Esa carpeta **no está en estos repositorios**: pídasela al responsable del proyecto si la necesita.

## 7. Problemas frecuentes

| Síntoma | Causa y solución |
|---|---|
| El login responde bien pero la aplicación vuelve a la pantalla de ingreso | La cookie no llega. Use `localhost` en `APP_URL`, `FRONTEND_URL` y `VITE_API_URL_AVANZAR`, y revise `CORS_ALLOWED_ORIGINS=http://localhost:1000` |
| Error de CORS en la consola del navegador | `CORS_ALLOWED_ORIGINS` no incluye `http://localhost:1000`. Después de cambiar `.env`, ejecute `php artisan config:clear` y reinicie `php artisan serve` |
| Los mensajes de validación salen en inglés | Falta `APP_LOCALE=es` en `.env` |
| "Acceso no autorizado" en un módulo | El rol de su usuario no tiene ese permiso. Pruebe con otro rol (tabla del paso 4.2) |
| Un usuario no ve pacientes | No tiene sede asignada. Los del script ya la tienen |
| No llega el código de recuperación o de invitación | Con `MAIL_MAILER=log` está en `storage/logs/laravel.log`. No comparta ese archivo |
| `npm run dev` dice que el puerto 1000 está ocupado | El puerto es fijo (`strictPort`). Cierre el otro proceso |
| `npm ci` falla | Es conocido (A37). Use `npm install --no-package-lock` |
| La consulta externa no deja registrar | Es esperado: el formato `CONSULTA_EXTERNA` no tiene versión publicada hasta que el cliente entregue los campos (N1) |

## 8. Reglas del proyecto que debe conocer

- Use solo **datos ficticios**: correos `@example.invalid` y documentos que empiecen por `98`.
- No suba credenciales ni archivos `.env` con valores. No reutilice los valores del `.env` versionado (R-02).
- Las migraciones son **solo aditivas**: no se borran tablas ni columnas heredadas.
- Lo firmado (historia clínica, escalas, programas y evoluciones) es inmutable. Se protege con `php artisan auditoria:proteger`, que conviene ejecutar en entornos compartidos.
- El estado y las decisiones se registran en el cerebro (regla en `Como actualizar el cerebro`).

## 9. macOS y Linux

Los pasos son los mismos, con estas equivalencias:

| En Windows (PowerShell) | En macOS y Linux |
|---|---|
| `Copy-Item .env.example .env -Force` | `cp .env.example .env` |
| `New-Item database\database.sqlite -ItemType File -Force` | `touch database/database.sqlite` |
| `Set-Content .env.local "..."` | `echo 'VITE_API_URL_AVANZAR=http://localhost:8000/api/' > .env.local` |

PHP se instala con `brew install php@8.3` o con el gestor de paquetes de su distribución.
