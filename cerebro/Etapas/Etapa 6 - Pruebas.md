---
tipo: etapa
estado: aprobada
aprobada: 2026-12-03
autorizada: 2026-12-03
ramas: etapa6-pruebas
---
# Etapa 6 — Pruebas y estabilización #etapa

Plan: `documentation/16-plan-etapa6.md`. Autorizada por el usuario ("inicia la etapa 6"), decisión 75.

## Decisiones del usuario
- **P1:** Vitest + Testing Library + jsdom en el frontend (dependencias de desarrollo nuevas).
- **P2:** MySQL 8 local instalado con winget para validar D16.
- **P3:** carga con un script propio indicativo.
- **P4:** lint del frontend en cero (113 errores heredados).

## Pasos
| Paso | Contenido | Estado |
|---|---|---|
| 6.1 | MySQL: migraciones, seeders, triggers y suite | hecho (`118cc6e`) |
| 6.2 | Matriz requisito → prueba y huecos | hecho (`1b3fc20`, `17-matriz-pruebas.md`) |
| 6.3 | Vitest en el frontend | hecho (`a073427`) |
| 6.4 | Lint en cero | hecho (`a073427`) |
| 6.5 | Carga indicativa | hecho (`1b3fc20`), hallazgos C1–C4 |
| 6.6 | Accesibilidad básica | hecho (`0d71d00`) |
| 6.7 | Cierre | hecho; **aprobada** ("Apruebo etapa 6", decisión 82) |

## Avance
- 2026-12-03: plan escrito, ramas creadas, instalación de MySQL iniciada.
- 2026-12-03: **MySQL 8.4.9** local (instancia de prueba en 127.0.0.1:3307, datos solo ficticios). Dos hallazgos reales de D16:
  1. Un índice de `autorizaciones` con nombre generado de 69 caracteres (límite MySQL 64) rompía la migración → nombre explícito.
  2. MySQL reordena las claves de las columnas JSON, así que el **hash de integridad** de lo firmado fallaba al releer → `App\Support\HashFirma` (forma canónica, acepta también el hash anterior).
  Resultado: 199 pruebas en verde en SQLite y en MySQL; 16 triggers de `auditoria:proteger` comprobados (UPDATE/DELETE de auditoría rechazados).
- 2026-12-03: **Vitest 4.1.12** (3.x tenía vulnerabilidades conocidas en tinypool/@vitest/mocker; 4.1.12 sin hallazgos de `npm audit`). 26 pruebas del frontend.
- 2026-12-03: **lint 113 → 0** sin cambiar la lógica. Hallazgo heredado sin corregir: `ForgotPassword` lee `err.errors` y el cliente expone `errores`, así que los errores 422 por campo no se muestran.

- 2026-12-03: matriz de pruebas y 2 pruebas nuevas del portal (201 en el backend).
- 2026-12-03: **carga indicativa** (`scripts/carga-indicativa.php`, MySQL, 2000 pacientes ficticios). El listado de pacientes tarda ~15 ms y el tablero ~0,5 s; el reporte de horas, ~2,6 s. **C1:** la planilla PDF de todas las EPS agota 2 GB (por EPS, ~10 s). C2: N+1 en el PDF de evoluciones. C3–C4: reportes y tablero crecen en memoria. Medido, no corregido (A39, A40).
- 2026-12-03: accesibilidad básica (`lang`, título, nombres accesibles, un `h1`). Pendientes nuevos A34–A40.
- 2026-12-03: **etapa aprobada** (decisión 82). Con autorización del usuario se corrigió A35: `ForgotPassword` muestra cada error por campo de un 422 (`dbd4fbe`, 29 pruebas del frontend). La etapa siguiente no está autorizada.
- 2026-12-03: **revisión en celular y tablet** a pedido del usuario (decisión 83, `19-revision-movil-tablet.md`). Navegador emulado a 375 y 768 px, datos ficticios. Ninguna pantalla desborda a lo ancho. Se corrigió:
  - el menú no se cerraba al navegar en celular;
  - los enlaces de acción medían 16 px; ahora tienen un área táctil de 32 px;
  - el relleno era doble en celular;
  - en el panel de firma, el trazo quedaba lejos del dedo si la tablet giraba.

  Commit `33e7ff0`, 32 pruebas del frontend. Falta probar en equipos reales (A38, A41).
- 2026-12-03: **rediseño con MUI** a pedido del usuario (decisión 84, rama `ui-mui`). Incluye:
  - el tema con el logo y los colores de la marca, y un radio de 4 px;
  - loaders con el icono de cada módulo y menús con iconos de MUI;
  - tooltips en los botones de solo icono;
  - un menú del usuario con Perfil (página nueva `/app/perfil`) y Cerrar sesión;
  - barras de desplazamiento con estilo.

  Se retiró `react-icons` y no quedan emojis. Commits `7cba6ed` (base) y `2b1a87e` (pantallas). Revisado a 1280, 768 y 375 px.
- 2026-12-03: más MUI a pedido del usuario (decisión 85, `fbfd211`, `0bfaae3`):
  - el login queda solo con el logo;
  - `Selector` reemplaza los selects nativos;
  - las tablas y listas usan componentes de MUI, y los `prompt` y `confirm` pasan a modales;
  - las validaciones se muestran en el campo con `useErroresCampo`.

  Hay 36 pruebas del frontend. Hallazgo A42: el backend responde la validación en inglés, porque no tiene `lang/es`.
- 2026-12-03: **validación en español** (decisión 86, backend `a824ad0`, rama `validacion-es`). Se agregó `lang/es` con nombres legibles de los campos y se activa con `APP_LOCALE=es`. Hay 204 pruebas del backend. El usuario pidió subir las ramas `validacion-es` y `ui-mui`, pero falló por falta de credenciales de GitHub en la sesión; queda pendiente que lo haga el usuario.
- 2026-12-03: a pedido del usuario, el **cerebro se versiona en el backend** (`cerebro/`, sincronizado con robocopy antes de cada commit). Hay una guía `GUIA-LOCAL.md` en los dos repositorios para que un colega levante el proyecto en local. El script `scripts/datos-locales.php` crea una sede, una EPS y usuarios ficticios por rol con claves aleatorias que solo se muestran en consola, y solo corre en local. Commits: backend `f303969`, frontend `3553ef5`.

Anterior: [[Etapa 5 - Portal externo]]
