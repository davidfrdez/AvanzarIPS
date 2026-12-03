# API Avanzar IPS — Guía para el frontend

**Stack:** Laravel 13 · PHP 8.3 · Sanctum · MySQL 8 (producción) / SQLite (desarrollo)
**Estado:** en desarrollo (Etapas 3, 4 y 5 aprobadas; Etapa 6, pruebas y estabilización, terminada y pendiente de aprobación). No está validada ni certificada frente a la normativa colombiana. No usar con datos reales.

- Especificación vigente (Etapa 5): [`docs/openapi-etapa5.json`](docs/openapi-etapa5.json) (OpenAPI 3.1). Las anteriores quedan como referencia histórica: [`docs/openapi-etapa3.json`](docs/openapi-etapa3.json), [`docs/openapi-etapa4a.json`](docs/openapi-etapa4a.json), [`docs/openapi-etapa4b.json`](docs/openapi-etapa4b.json) y [`docs/openapi-etapa4c.json`](docs/openapi-etapa4c.json).
- Zona horaria: `APP_TIMEZONE` (por defecto `America/Bogota`). Las fechas "de hoy" de agenda, citas y reportes usan esa zona.
- Documentación en vivo (solo `APP_ENV=local`): `/docs`, que genera Scramble.
- Instalación y operación: `documentation/11-guia-instalacion.md`, en el repositorio de documentación del proyecto.
- Esquema de BD generado desde las migraciones: [`database_schema.md`](database_schema.md).

---

## Quickstart

```bash
composer install
cp .env.example .env          # no reutilizar el .env versionado
php artisan key:generate
# Definir DB_* y SUPERADMIN_EMAIL / SUPERADMIN_PASSWORD (ver .env.example)
php artisan migrate --seed
php artisan serve             # http://127.0.0.1:8000
php artisan test              # SQLite en memoria
```

---

## Autenticación (Sanctum + cookie HttpOnly)

| Método | Ruta | Acceso | Descripción |
|--------|------|--------|-------------|
| `POST` | `/api/auth/login` | Pública (5/min) | Valida las credenciales y deja el token en la cookie `avanzar_token` (HttpOnly, SameSite=Lax) |
| `GET`  | `/api/auth/me` | Sesión | Usuario, `permisos` efectivos y `debe_cambiar_clave` |
| `POST` | `/api/auth/cambiar-password` | Sesión | `{password_actual, password, password_confirmation}` |
| `POST` | `/api/auth/logout` | Sesión | Revoca el token y borra la cookie |

Reglas para el navegador:
- Enviar `credentials: "include"`, `Accept: application/json` y `X-Requested-With: XMLHttpRequest`. Este último es obligatorio en POST, PUT y DELETE porque es la defensa CSRF.
- El token **no** se devuelve en el cuerpo del login. Con `AUTH_TOKEN_EN_RESPUESTA=true` sí se devuelve (`data.token`), y entonces se usa como `Authorization: Bearer`. Esto es solo para clientes que no son navegador.
- Si `debe_cambiar_clave` es `true`, el resto de la API responde `403` hasta que se cambie la clave.
- Bloqueo tras N intentos fallidos, cierre por inactividad y expiración del token: todos se configuran en `parametros`.

**Respuesta 200 del login:**
```json
{
  "status": "success",
  "message": "Ingreso exitoso",
  "data": {
    "user": { "id": 1, "nombre": "…", "correo": "…", "esta_activo": true, "rol_id": 4,
              "rol": { "id": 4, "nombre": "Superadmin" }, "permisos": ["usuarios.ver", "…"] },
    "debe_cambiar_clave": true
  }
}
```

---

## Recuperación de contraseña (OTP)

Flujo de 3 pasos. El código caduca y admite un número limitado de intentos (ver `parametros`). Las respuestas son idénticas exista o no el correo.

| Método | Ruta | Acceso | Body |
|--------|------|--------|------|
| `POST` | `/api/password/forgot`   | Pública (5/min) | `{correo}` |
| `POST` | `/api/password/validate` | Pública (10/min) | `{correo, code}` |
| `POST` | `/api/password/reset`    | Pública (5/min) | `{correo, code, password, password_confirmation}` |

---

> **Nota:** pacientes, ingreso, historia clínica, consentimientos y WeeFIM se rediseñaron en el bloque 4a (sección siguiente). Citas, árbol clínico, terapias, los formularios heredados y el PDF siguen con el comportamiento anterior; la rehabilitación nueva (bloque 4b) y la consulta externa (bloque 4c) usan tablas propias y no los modifican. La fuente de verdad es `docs/openapi-etapa5.json`.

## 👥 Usuarios, roles y catálogos

| Método | Ruta | Permiso requerido (basta uno) |
|--------|------|-------------------------------|
| `GET`    | `/api/roles`                       | `roles.ver`, `usuarios.ver`, `usuarios.crear`, `usuarios.editar` |
| `GET`    | `/api/permisos`                    | `roles.ver` |
| `POST` / `PUT` | `/api/roles`, `/api/roles/{rol}` | `roles.gestionar` (sin borrado; los roles de sistema conservan su nombre) |
| `GET`    | `/api/especialidades`              | Sesión |
| `POST` / `GET` / `PUT` / `DELETE` | `/api/especialidades[/{id}]` | `especialidades.gestionar` |
| `GET`    | `/api/sedes`, `/api/eps`           | Sesión |
| `POST` / `PUT` | `/api/sedes[/{id}]`, `/api/eps[/{id}]` | `catalogos.gestionar` (nunca se borran) |
| `GET`    | `/api/parametros`, `/api/parametros/{clave}/historial` | `parametros.ver`, `parametros.gestionar` |
| `PUT`    | `/api/parametros/{clave}`          | `parametros.gestionar` (queda en historial) |
| `GET`    | `/api/usuarios`                    | `usuarios.ver`. **Paginado** (`data`, `links`, `meta`). Filtros: `buscar`, `rol_id`, `sede_id`, `activo`, `por_pagina` |
| `POST`   | `/api/usuarios`                    | `usuarios.crear` |
| `GET`    | `/api/usuarios/{user}`             | `usuarios.ver` |
| `PUT`    | `/api/usuarios/{user}`             | `usuarios.editar` |
| `DELETE` | `/api/usuarios/{user}`             | `usuarios.editar` (borrado lógico y revocación de sesiones) |
| `PUT`    | `/api/usuarios/{user}/desactivar`, `/activar` | `usuarios.editar` |
| `GET`    | `/api/medicos`                     | `agenda.ver`, `citas.crear`, `usuarios.ver` |

Reglas:
- Al crear un usuario, o cuando un administrador le fija la clave, el usuario debe cambiarla en su siguiente ingreso.
- Nadie puede desactivarse, borrarse ni cambiarse el rol a sí mismo.
- No se pueden asignar roles con permisos administrativos que el actor no tenga.

### `POST /api/usuarios`
```json
{ "nombre": "Profesional Ficticio", "correo": "ficticio@example.invalid", "rol_id": 2,
  "especialidad_id": 1, "sedes": [1], "password": "<contraseña>" }
```

---

## 🏥 Bloque 4a: pacientes, ingreso, historia clínica, consentimientos y WeeFIM

Todas las rutas exigen sesión y el permiso indicado (basta uno). Las rutas con `{paciente}` aplican el **alcance por sede** (decisión 39): un paciente fuera de las sedes del usuario responde `404`. El permiso `pacientes.todas_sedes` levanta ese límite. Los detalles completos de cada cuerpo y respuesta están en `docs/openapi-etapa4a.json`.

### Catálogos (cualquier usuario con sesión)

| Método | Ruta | Notas |
|--------|------|-------|
| `GET` | `/api/tipos-documento`, `/api/sedes`, `/api/eps`, `/api/documentos-ingreso` | Solo activos; `?todos=1` incluye inactivos. Escritura con `catalogos.gestionar` |
| `GET` | `/api/cie10?buscar=&sexo=&edad=` | Paginado. **El catálogo se entrega vacío:** se carga desde el archivo oficial del cliente con `php artisan catalogos:importar-cie10 <csv>` |

### Pacientes y responsables

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` | `/api/pacientes?buscar=&sede_id=&eps_id=&documento_provisional=&por_pagina=` | `pacientes.ver`, `pacientes.buscar` (paginado) |
| `GET` | `/api/pacientes/{paciente}` | `pacientes.ver`, `pacientes.buscar` |
| `POST` | `/api/pacientes` | `pacientes.crear` |
| `PUT` | `/api/pacientes/{paciente}` | `pacientes.editar` |
| `POST` / `PUT` | `/api/pacientes/{paciente}/responsables[/{responsable}]` | `pacientes.editar` |
| `GET` / `POST` | `/api/pacientes/plantilla-excel`, `/api/pacientes/importar-excel` | `pacientes.carga_masiva` (la carga exige `sede_id`) |

Reglas: el paciente es único por **tipo + número de documento** (un duplicado responde `409`). Con el tipo `PROV` el sistema genera un número provisional, que se reemplaza después por el documento real. La sede y la EPS se toman del catálogo. Un paciente tiene como máximo 2 responsables activos, y solo uno de ellos es firmante.

### Ingreso administrativo y episodios

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` | `/api/pacientes/{paciente}/ingreso` | `pacientes.ver` |
| `POST` / `PUT` | `/api/pacientes/{paciente}/ingreso` | `ingresos.gestionar` |
| `PUT` | `/api/pacientes/{paciente}/ingreso/documentos/{codigo}` | `ingresos.gestionar` (`estado`: SI, NO o NA) |
| `POST` | `/api/pacientes/{paciente}/ingreso/documentos/{codigo}/adjunto` | `ingresos.gestionar` (multipart `archivo`: PDF, JPG o PNG de hasta 10 MB) |
| `GET` | `/api/pacientes/{paciente}/adjuntos/{adjunto}` | `pacientes.ver` (descarga auditada) |
| `GET` | `/api/pacientes/{paciente}/episodios` | `pacientes.ver` |
| `POST` / `PUT` | `/api/pacientes/{paciente}/episodios[/{episodio}]` | `episodios.gestionar` |

Hay un ingreso por paciente (un segundo responde `409`). Al crearlo se abren los episodios del servicio de destino. Un episodio pasa por `activo`, `en_pausa` y `cerrado`; para cerrarlo se exige un motivo y no se puede reabrir. Para cambiar de servicio se abre un episodio nuevo con `origen_episodio_id`.

### Historia clínica y formatos

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` | `/api/pacientes/{paciente}/historia-clinica` | `hc.ver` |
| `POST` | `/api/pacientes/{paciente}/hc-documentos` | `hc.registrar` (`formato` = código, p. ej. `HC_INGRESO`) |
| `GET` / `PUT` | `/api/pacientes/{paciente}/hc-documentos/{documento}` | `hc.ver` / `hc.registrar` (solo el autor, y solo en borrador) |
| `POST` | `/api/pacientes/{paciente}/hc-documentos/{documento}/firmar` | `hc.firmar` (`{password}`) |
| `POST` | `/api/pacientes/{paciente}/hc-documentos/{documento}/aclaraciones` | `hc.firmar` (`{texto, password}`) |
| `GET` / `POST` / `PUT` | `/api/formatos[/{formato}[/versiones/{version}[/publicar|/retirar]]]` | `hc.registrar` para leer; `formatos.gestionar` para el resto |

Firmar exige la contraseña del profesional y que su usuario tenga `documento_identidad` y `profesion`. La firma estampa un sello y un SHA-256. Un documento firmado es **inmutable**: las correcciones se hacen con notas de aclaración firmadas. Las lecturas quedan auditadas.

### Consentimientos

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` | `/api/pacientes/{paciente}/consentimientos` | `consentimientos.ver` (plantillas aplicables y registros) |
| `POST` | `/api/pacientes/{paciente}/consentimientos` | `consentimientos.registrar` (`firma_png` en base64) |
| `POST` | `/api/pacientes/{paciente}/consentimientos/{id}/revocar` | `consentimientos.registrar` |
| `GET` | `/api/pacientes/{paciente}/consentimientos/{id}/pdf` | `consentimientos.ver` |
| `GET` / `POST` / `PUT` | `/api/consentimiento-plantillas[...]` | `consentimientos.gestionar` (versiones con texto: borrador → publicada → retirada) |

**Las plantillas se entregan sin texto (N10):** no se puede firmar hasta que la institución cargue y publique el texto oficial. Si el paciente es menor de edad (parámetro `consentimientos.edad_mayoria`), firma el responsable marcado como firmante. La imagen de la firma se guarda cifrada y la API nunca la devuelve.

### Escala WeeFIM

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` | `/api/escalas/weefim/definicion` | `hc.ver`, `hc.registrar` |
| `GET` | `/api/pacientes/{paciente}/escalas[/{escala}]` | `hc.ver` |
| `POST` | `/api/pacientes/{paciente}/escalas` | `hc.firmar` (`{tipo: "weefim", fecha_aplicacion, episodio_id?, puntajes{18 ítems 1-7}, observaciones?, password}`) |

El servidor calcula DOM MOTOR, DOM COGN, el total (máximo 126) y el porcentaje. La escala queda firmada en un solo paso y es inmutable.

> Las tablas heredadas (`historias_clinicas_ingreso`, `consentimientos_legales`, `escalas_weefim`) y sus rutas siguen existiendo sin cambios (decisión D9: no se borra nada sin autorización).

---

## 🧩 Bloque 4b: rehabilitación, agenda y evolución

Detalle completo en `docs/openapi-etapa4b.json`. Además del alcance por sede, el **profesional** (`evoluciones.registrar` sin `agenda.asignar`) solo accede al programa y las evoluciones de los pacientes a su cargo: asignados hoy, con un programa o una valoración de área suyos (decisión 48, `App\Support\AlcanceClinico`). Los demás responden `404`.

### Catálogos (4b.1)

| Método | Ruta | Permiso de escritura |
|--------|------|---------|
| `GET` / `POST` / `PUT` | `/api/areas-intervencion`, `/api/canales-aprendizaje`, `/api/niveles-funcionalidad` | `objetivos.gestionar` |
| `GET` / `POST` / `PUT` | `/api/modalidades-horas`, `/api/consultorios` | `catalogos.gestionar` |
| `GET` / `POST` / `PUT` | `/api/objetivos-rehabilitacion` | lectura `objetivos.ver`; escritura `objetivos.gestionar` |

Nada se borra; se desactiva. Los objetivos reales se cargan con `php artisan catalogos:importar-objetivos <F2.xlsx> [--simular] [--omitir-repetidos]`, que solo lee las hojas de catálogo.

### Valoración inicial y programa (4b.2, 4b.3)

La valoración por área es un documento de HC con el formato `VALORACION_AREA` (rutas de `hc-documentos` con `area_id`).

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` | `/api/pacientes/{paciente}/programas[/{programa}[/pdf]]` | `programas.ver` (auditado) |
| `POST` / `PUT` | `/api/pacientes/{paciente}/programas[/{programa}]` | `programas.registrar` |
| `POST` | `/api/pacientes/{paciente}/programas/{programa}/firmar` | `programas.registrar` (`{password}`) |

### Autorizaciones, cronograma y sesiones (4b.4)

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` / `POST` / `PUT` | `/api/pacientes/{paciente}/autorizaciones[/{autorizacion}]`, `.../anular` | `autorizaciones.gestionar` |
| `GET` | `/api/cronogramas?anio=&mes=` | `cronogramas.gestionar`, `agenda.ver` |
| `POST` | `/api/cronogramas/lote` | `cronogramas.gestionar` (todo o nada) |
| `GET` / `POST` / `PUT` | `/api/pacientes/{paciente}/cronogramas[/{cronograma}[/sesiones]]` | `cronogramas.gestionar` |
| `POST` | `/api/sesiones/{sesion}/cancelar`, `/reprogramar` | `cronogramas.gestionar` |

### Llegada, asignación y agenda (4b.5)

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` | `/api/agenda/tablero?fecha=` | `agenda.checkin`, `agenda.asignar` |
| `GET` | `/api/agenda/profesionales` | `agenda.asignar` |
| `GET` | `/api/agenda/mia?fecha=` | `evoluciones.registrar` |
| `POST` | `/api/sesiones/{sesion}/checkin`, `/no-asistio` | `agenda.checkin` |
| `PUT` | `/api/sesiones/{sesion}/asignacion` | `agenda.asignar` (`{profesional_id, consultorio_id?, grupo?}`) |
| `POST` | `/api/sesiones/{sesion}/retirar` | `agenda.asignar` |

El tablero incluye el último profesional que atendió, una sugerencia que no se aplica sola, alertas de capacidad por consultorio y hora, una `version` para detectar cambios y el intervalo de consulta (`agenda.intervalo_actualizacion_seg`).

### Evolución (4b.6)

| Método | Ruta | Permiso |
|--------|------|---------|
| `POST` | `/api/sesiones/{sesion}/evoluciones` | `evoluciones.registrar` (`{area_id}`; solo el asignado, desde 15 min antes del fin) |
| `GET` / `PUT` | `/api/evoluciones/{evolucion}` | `evoluciones.ver` / `evoluciones.registrar` (el `PUT` lleva `version`; si no coincide, `409`) |
| `POST` | `/api/evoluciones/{evolucion}/firmar` | `evoluciones.registrar` (`{password}`) |
| `POST` | `/api/evoluciones/{evolucion}/anular` | `evoluciones.registrar` (`{motivo, password?}`) |
| `GET` | `/api/pacientes/{paciente}/evoluciones[/pdf]?desde=&hasta=` | `evoluciones.ver` (PDF F-GDG-020, solo firmadas) |
| `GET` / `POST` / `PUT` | `/api/plantillas-evolucion[/{plantilla}]` | `plantillas_evolucion.gestionar` (lectura también con `evoluciones.registrar`) |

Una evolución firmada no cambia (modelo y, con `auditoria:proteger`, triggers). El número de sesión se asigna al firmar.

## 🩺 Bloque 4c: consulta externa y reportes

Detalle completo en `docs/openapi-etapa4c.json`. El **especialista** (`ordenes_programa.registrar` sin `citas_consulta.gestionar`) solo ve sus citas, controles y órdenes. El resto aplica el alcance por sede.

### Citas y consulta (4c.1, 4c.2)

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` | `/api/citas-consulta/especialistas?sede_id=` | `citas_consulta.gestionar` |
| `GET` | `/api/citas-consulta?desde=&hasta=&especialista_id=&estado=&paciente_id=` | `citas_consulta.ver` o `citas_consulta.gestionar` |
| `GET` / `POST` | `/api/pacientes/{paciente}/citas-consulta` | ver / `citas_consulta.gestionar` (`{especialista_id, fecha, hora_inicio, motivo?, control_id?}`) |
| `POST` | `/api/citas-consulta/{cita}/confirmar`, `/cancelar` (`{motivo}`), `/no-asistio`, `/reprogramar` (`{fecha, hora_inicio, motivo, especialista_id?}`) | `citas_consulta.gestionar` |
| `POST` | `/api/citas-consulta/{cita}/consulta` | `hc.registrar` (solo el especialista de la cita, el mismo día). Crea el documento de HC del formato `CONSULTA_EXTERNA` |

La consulta se edita y firma con las rutas de historia clínica (`PUT /api/pacientes/{p}/hc-documentos/{d}` y `POST .../firmar`). Al firmarla, la cita queda `atendida`. El documento `CONSULTA_EXTERNA` solo se crea desde una cita, y el formato no tiene versión publicada hasta que Avanzar entregue los campos (N1). La duración de la cita sale del parámetro `consulta.duracion_cita_min`. No se permiten cruces de horario para el especialista ni para el paciente.

### Controles y órdenes de programa (4c.3)

| Método | Ruta | Permiso |
|--------|------|---------|
| `POST` | `/api/citas-consulta/{cita}/control` | `hc.firmar` (`{fecha_sugerida?, nota?}`; por defecto, la fecha + `consulta.meses_control_sugerido` meses) |
| `GET` | `/api/controles-consulta?estado=&hasta=` | `citas_consulta.ver` o `citas_consulta.gestionar` (cada fila trae `vencido`) |
| `POST` | `/api/controles-consulta/{control}/descartar` | `citas_consulta.gestionar` (`{motivo}`) |
| `POST` | `/api/citas-consulta/{cita}/ordenes-programa` | `ordenes_programa.registrar` (`{horas_ordenadas, observaciones?}`; requiere la consulta firmada por el autor) |
| `GET` | `/api/ordenes-programa?estado=`, `/api/pacientes/{paciente}/ordenes-programa` | `episodios.gestionar` o `ordenes_programa.registrar` |
| `POST` | `/api/ordenes-programa/{orden}/atender` | `episodios.gestionar` (`{episodio_id?}`: sin él se abre un episodio de rehabilitación con origen en la consulta) |
| `POST` | `/api/ordenes-programa/{orden}/anular` | `ordenes_programa.registrar` (solo el autor, `{motivo}`) |

### Reportes (4c.4–4c.6)

| Método | Ruta | Permiso |
|--------|------|---------|
| `GET` | `/api/reportes/horas?anio=&mes=&eps_id=&sede_id=&paciente_id=` | `reportes.horas` |
| `GET` | `/api/reportes/planilla?anio=&mes=&eps_id=&sede_id=&formato=xlsx\|pdf` | `reportes.horas` (`xlsx` también exige `datos.exportar`) |
| `GET` | `/api/reportes/indicadores?desde=&hasta=&eps_id=&sede_id=&profesional_id=&area_id=` | `dashboards.ver` |
| `GET` | `/api/reportes/indicadores/excel?...` | `dashboards.ver` y `datos.exportar` |

Hora realizada = sesión con evolución firmada (1 sesión = 1 hora, provisional, A12). El CUPS es el que tiene cada autorización (N3). Los indicadores son cifras base, sin porcentajes ni rangos 100/80/50 (N4). La planilla no reemplaza el archivo RIPS (N2). Cada descarga queda auditada (`EXPORTAR`), sin datos personales en el detalle.

## 🌐 Etapa 5: portal externo (pacientes y responsables)

Detalle completo en `docs/openapi-etapa5.json`. Decisión 69: Admisión invita, el portal solo muestra consentimientos (no la HC), las PQRS tienen radicado y flujo, y WhatsApp queda fuera.

- **Cuentas:** son filas de `usuarios` con el rol `Portal` (permiso único `portal.usar`) y **sin sedes**, así que ninguna consulta interna les devuelve pacientes. El rol Portal no se asigna ni se cambia desde Usuarios. Un correo de usuario interno no se reutiliza (409).
- **Acceso:** `portal_accesos` une la cuenta con un paciente (`responsable_id` nulo = el propio paciente adulto, según `consentimientos.edad_mayoria`). Se valida en cada lectura: acceso `activo` y, si es de un responsable, responsable activo en la ficha. Revocar el último acceso desactiva la cuenta y cierra sus sesiones. Los accesos no se borran.
- **Invitación:** código de 8 caracteres (solo su hash) con vigencia `portal.invitacion_horas` (72, A VALIDAR) e intentos `seguridad.otp_max_intentos`. El correo lleva solo el código y el enlace a `/portal/activar`.

| Método | Ruta | Permiso |
|--------|------|---------|
| `POST` | `/api/portal/activar` (`{correo, codigo, password, password_confirmation}`) | público, 5/min; respuesta idéntica ante cualquier fallo |
| `GET` / `POST` | `/api/pacientes/{paciente}/portal-accesos` (`{responsable_id?}`) | `portal.gestionar` (Admisión), alcance por sede |
| `POST` | `/api/portal-accesos/{acceso}/reenviar`, `/revocar` (`{motivo}`) | `portal.gestionar` |
| `GET` | `/api/portal/pacientes` | `portal.usar` (documento enmascarado) |
| `GET` | `/api/portal/pacientes/{p}/citas` | `portal.usar`: sesiones `programada` y citas de consulta abiertas desde hoy, **sin motivo** |
| `GET` | `/api/portal/pacientes/{p}/consentimientos`, `.../{c}/pdf` | `portal.usar`: solo los firmados (o revocados) por la misma persona del acceso |
| `POST` | `/api/portal/pacientes/{p}/pqrs` (`{tipo, asunto, descripcion}`) | `portal.usar`, 10/min |
| `GET` | `/api/portal/pqrs`, `/api/portal/pqrs/{pqrs}` | `portal.usar`: solo las propias, sin la nota interna |
| `GET` | `/api/pqrs?estado=abiertas\|recibida\|en_tramite\|respondida\|cerrada&vencidas=1`, `/api/pqrs/{pqrs}` | `pqrs.gestionar` (Coordinador, propuesta A26) |
| `POST` | `/api/pqrs/{pqrs}/tramitar` (`{nota?}`), `/responder` (`{respuesta}`), `/cerrar` | `pqrs.gestionar` |

PQRS: radicado `PQRS-AAAA-NNNNNN`, tipos petición/queja/reclamo/sugerencia/felicitación, flujo `recibida → en_tramite → respondida → cerrada`. Vence a los `pqrs.dias_habiles_respuesta` días hábiles (15, A VALIDAR jurídicamente; lunes a viernes, **sin descontar festivos**, A13). Lo radicado y la respuesta no se modifican; nada se borra. Cada lectura del portal queda auditada (`CONSULTAR`). El dashboard suma el bloque `pqrs` (abiertas y vencidas) para quien tiene `pqrs.gestionar`.

## 🧪 Etapa 6: pruebas y estabilización

- **Suite:** `php artisan test` (SQLite en memoria). La misma suite pasa en **MySQL 8.4** configurando la conexión con variables de entorno hacia una base vacía de pruebas (guía de instalación, sección 6f). No edite el `.env` versionado.
- **Hash de firma (`App\Support\HashFirma`):** el hash de integridad se calcula sobre una forma canónica (claves ordenadas), porque MySQL reordena las claves de las columnas JSON. Los registros firmados antes siguen verificando.
- **Matriz requisito → prueba:** `documentation/17-matriz-pruebas.md`.
- **Carga indicativa:** `php scripts/carga-indicativa.php`. Solo corre fuera de producción y con una base cuyo nombre termine en `_carga`, porque la borra y la recrea con datos ficticios. Sus tiempos no representan la capacidad de un servidor.

### 📥 Cargas masivas por Excel

> **Catálogo de cargas:** `GET /api/cargas-masivas` devuelve la lista de tipos disponibles (con su URL de plantilla, URL de import y flag `disponible`). El frontend debe consumir este endpoint y renderizar la pantalla dinámicamente, **sin hardcodear rutas**.

| Tipo | Plantilla | Import | Estado |
|------|-----------|--------|--------|
| **Pacientes** | `GET /api/pacientes/plantilla-excel` | `POST /api/pacientes/importar-excel` | ✅ Disponible |
| **Citas** (ejemplo) | `GET /api/cargas-masivas/citas/plantilla` | _(no implementado)_ | 🟡 Solo plantilla |
| **Usuarios** (ejemplo) | `GET /api/cargas-masivas/usuarios/plantilla` | _(no implementado)_ | 🟡 Solo plantilla |

Las plantillas de **citas** y **usuarios** existen para que el equipo y el frontend puedan diseñar contra un contrato concreto cuando se prioricen esos imports. Hoy solo descargan el xlsx con encabezados + 1 fila de ejemplo.

**Auditoría:** cada import masivo escribe un registro en `auditoria_cambios` con `accion='CARGA_MASIVA'`, además de los registros individuales que cada modelo genera vía el trait `Auditable`. El registro de batch incluye nombre de archivo, total procesado, total insertado, total con errores y la lista de cédulas creadas.

#### Pacientes (flujo completo)

Permiso requerido: `pacientes.crear`.

#### `GET /api/pacientes/plantilla-excel`
Descarga `plantilla_pacientes.xlsx`. Trae dos hojas:

- **Pacientes** — encabezados oficiales + una fila de ejemplo.
- **Catálogos** — valores válidos para `tipo_documento` (CC, TI, CE, RC, PA, PE) y `sexo` (M, F).

> En el frontend usar `responseType: 'blob'` (axios) o `fetch().blob()` y disparar la descarga con un `<a download>`.

#### `POST /api/pacientes/importar-excel`
**Content-Type:** `multipart/form-data`
**Campo:** `archivo` (xlsx/xls, máx. 5 MB)

**Reglas:**
- **Tope:** 500 filas por archivo (las adicionales se ignoran y `data.excedio_limite = true`).
- **Best-effort:** las filas válidas se insertan; las inválidas se devuelven con detalle.
- Cada paciente se crea en su propia transacción → un fallo no aborta el lote.
- Reusa exactamente las mismas reglas de `POST /api/pacientes` (cédula única, enums, fecha ≤ hoy, etc.).
- **Filas vacías** se ignoran (no cuentan como error).

**Códigos de respuesta:**
| Código | Cuándo |
|--------|--------|
| `201` | Todas las filas insertadas, cero errores |
| `207` | Éxito parcial — hubo filas válidas e inválidas |
| `403` | Falta permiso `pacientes.crear` |
| `422` | El archivo no es xlsx/xls válido o pesa más de 5 MB |

**Response 207 (ejemplo):**
```json
{
  "status": "success",
  "message": "2 pacientes importados, 1 con errores.",
  "data": {
    "total_filas_procesadas": 3,
    "total_insertadas": 2,
    "insertadas": [
      { "fila": 2, "cedula": "1000000001" },
      { "fila": 3, "cedula": "1000000002" }
    ],
    "total_errores": 1,
    "errores": [
      {
        "fila": 4,
        "cedula": "1000000001",
        "errores": {
          "cedula": ["Ya existe un paciente registrado con este número de documento."]
        }
      }
    ],
    "limite_filas": 500,
    "excedio_limite": false
  }
}
```

**Cómo probar manualmente (curl):**
```bash
# 1) Descarga la plantilla
curl -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8000/api/pacientes/plantilla-excel \
  -o plantilla_pacientes.xlsx

# 2) Llena la hoja "Pacientes" con tus filas y súbela
curl -X POST http://127.0.0.1:8000/api/pacientes/importar-excel \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -F "archivo=@plantilla_pacientes.xlsx"
```

**Cómo probar desde Scalar (`/docs`):**
1. Login → copia el token en el candado superior.
2. Endpoint **GET `/api/pacientes/plantilla-excel`** → "Try It" → descarga el xlsx.
3. Llénalo localmente (respeta los enums de la hoja "Catálogos").
4. Endpoint **POST `/api/pacientes/importar-excel`** → en el body multipart, selecciona el archivo en el campo `archivo` → "Send".

**Cómo consumirlo desde el frontend (axios):**
```js
// Descargar plantilla
const blob = await axios.get('/api/pacientes/plantilla-excel', {
  responseType: 'blob',
  headers: { Authorization: `Bearer ${token}` },
});
const url = URL.createObjectURL(blob.data);
Object.assign(document.createElement('a'), { href: url, download: 'plantilla_pacientes.xlsx' }).click();

// Importar Excel
const fd = new FormData();
fd.append('archivo', file); // file = input[type=file].files[0]
const { data } = await axios.post('/api/pacientes/importar-excel', fd, {
  headers: { Authorization: `Bearer ${token}` }, // NO seteen Content-Type, axios lo arma con boundary
});
console.log(data.data.total_insertadas, data.data.errores);
```

#### Catálogo y plantillas ejemplo

##### `GET /api/cargas-masivas`
Lista los tipos de carga masiva disponibles. Diseñado para que el frontend renderice la pantalla "Cargas masivas" sin hardcodear nada.

**Response 200:**
```json
{
  "status": "success",
  "data": [
    {
      "key": "pacientes",
      "nombre": "Pacientes",
      "descripcion": "Carga masiva de pacientes en la tabla `pacientes`. Tope 500 filas.",
      "plantilla_url": "/api/pacientes/plantilla-excel",
      "import_url": "/api/pacientes/importar-excel",
      "disponible": true,
      "permiso": "pacientes.crear",
      "tope_filas": 500
    },
    {
      "key": "citas",
      "nombre": "Citas (ejemplo, no implementado)",
      "descripcion": "Plantilla ejemplo para futura carga masiva de citas. Solo descarga; el import aún no está disponible.",
      "plantilla_url": "/api/cargas-masivas/citas/plantilla",
      "import_url": null,
      "disponible": false,
      "permiso": "pacientes.crear",
      "tope_filas": null
    },
    {
      "key": "usuarios",
      "nombre": "Usuarios (ejemplo, no implementado)",
      "descripcion": "Plantilla ejemplo para futura carga masiva de personal/médicos. Solo descarga; el import aún no está disponible.",
      "plantilla_url": "/api/cargas-masivas/usuarios/plantilla",
      "import_url": null,
      "disponible": false,
      "permiso": "usuarios.crear",
      "tope_filas": null
    }
  ]
}
```

##### `GET /api/cargas-masivas/citas/plantilla`
Descarga `plantilla_citas.xlsx` con columnas: `paciente_id`, `medico_id`, `especialidad_id`, `programada_para` (formato `YYYY-MM-DD HH:MM:SS`).

##### `GET /api/cargas-masivas/usuarios/plantilla`
Descarga `plantilla_usuarios.xlsx` con columnas: `nombre`, `correo`, `rol_id`, `especialidad_id`, `esta_activo`.
> El `password` **no** va en la plantilla por seguridad. Cuando se implemente el import, se generará un temporal y se forzará reset al primer login.

#### Cómo añadir una nueva carga masiva (guía rápida)

1. Crear `app/Exports/PlantillaXxxxExport.php` (sigue el patrón de `PlantillaCitasExport`).
2. Crear `app/Imports/XxxxImport.php` con las reglas reusando el `FormRequest` existente del create individual.
3. Crear `XxxxImportController` con `plantilla()` + `import()`. Reusa el patrón de `PacienteImportController`.
4. Registrar las dos rutas en `routes/api.php` **antes** de cualquier ruta con `{xxxx}` parametrizada.
5. Añadir la entrada al array de `CargasMasivasController::index()` con `disponible: true`.
6. Añadir registro de auditoría con `accion: AccionAuditoria::CARGA_MASIVA` y `nombre_tabla` = la tabla destino.
7. Documentar en este README y agregar tests en `tests/Feature/`.

---

## 📅 Citas

| Método | Ruta | Auth | Descripción |
|--------|------|------|-------------|
| `GET`  | `/api/citas`        | 🔒 | Listado con filtros opcionales: `paciente_id`, `medico_id`, `desde`, `hasta`. |
| `POST` | `/api/citas`        | 🔒 | Crea una cita. Valida que el profesional **no tenga** otra cita en el mismo `programada_para` (responde 422 si hay colisión). |
| `POST` | `/api/citas/batch`  | 🔒 | Agenda **varias terapias/citas** del mismo paciente en un solo request. |

**Body `POST /api/citas`:**
```json
{
  "paciente_id": 1,
  "medico_id": 2,
  "especialidad_id": 2,
  "programada_para": "2026-05-20 10:00:00"
}
```

**Body `POST /api/citas/batch` (agendar varias terapias del paciente):**
```json
{
  "paciente_id": 1,
  "citas": [
    { "medico_id": 2, "especialidad_id": 2, "programada_para": "2026-05-20 09:00:00" },
    { "medico_id": 3, "especialidad_id": 3, "programada_para": "2026-05-20 10:00:00" },
    { "medico_id": 4, "especialidad_id": 4, "programada_para": "2026-05-20 11:00:00" }
  ]
}
```
Devuelve `{creadas, errores, data}` — best-effort: las que tienen colisión se reportan en `errores`, las demás se crean.

---

## 🌳 Árbol Clínico (Objetivos → Actividades → Respuestas)

CRUD completo del árbol jerárquico para el componente `ActivitiesManager` del frontend. **Eliminar un nodo padre con hijos retorna 409**.

### Objetivos
| Método | Ruta | Auth | Permiso |
|--------|------|------|---------|
| `GET`    | `/api/objetivos`             | 🔒 | — |
| `POST`   | `/api/objetivos`             | 🔒 | `objetivos.gestionar` |
| `GET`    | `/api/objetivos/{objetivo}`  | 🔒 | — |
| `PUT`    | `/api/objetivos/{objetivo}`  | 🔒 | `objetivos.gestionar` |
| `DELETE` | `/api/objetivos/{objetivo}`  | 🔒 | `objetivos.gestionar` |

### Actividades (rama)
| Método | Ruta | Auth | Permiso |
|--------|------|------|---------|
| `POST`   | `/api/actividades`               | 🔒 | `objetivos.gestionar` |
| `PUT`    | `/api/actividades/{actividad}`   | 🔒 | `objetivos.gestionar` |
| `DELETE` | `/api/actividades/{actividad}`   | 🔒 | `objetivos.gestionar` |

### Respuestas (hoja)
| Método | Ruta | Auth | Permiso |
|--------|------|------|---------|
| `POST`   | `/api/respuestas`             | 🔒 | `objetivos.gestionar` |
| `PUT`    | `/api/respuestas/{respuesta}` | 🔒 | `objetivos.gestionar` |
| `DELETE` | `/api/respuestas/{respuesta}` | 🔒 | `objetivos.gestionar` |

### Ejemplos
```json
// POST /api/objetivos
{ "nombre": "Mejorar Movilidad", "descripcion": "Aumentar rango de movimiento" }

// POST /api/actividades
{ "objetivo_id": 1, "nombre": "Estiramiento pasivo" }

// POST /api/respuestas
{ "actividad_id": 1, "texto_predeterminado": "Logro completado sin dolor" }
```

`GET /api/objetivos` retorna el árbol completo:
```json
{
  "data": [
    {
      "id": 1, "nombre": "Mejorar Movilidad",
      "actividades": [
        { "id": 1, "nombre": "Estiramiento pasivo",
          "respuestas": [ { "id": 1, "texto_predeterminado": "..." } ] }
      ]
    }
  ]
}
```

---

## ⚕️ Terapias (Evolución diaria)

| Método | Ruta | Auth | Permiso |
|--------|------|------|---------|
| `GET`  | `/api/terapias` | 🔒 | — |
| `POST` | `/api/terapias` | 🔒 | `terapias.registrar` |

`POST` registra una evolución clínica. Se permiten **varias terapias por paciente el mismo día y especialidad** (formato F-GDG-020 admite múltiples sesiones diarias). Acepta `fecha_hora` opcional para registros retroactivos. La firma se cifra con AES-256 vía cast `encrypted` (no exponer en respuestas).

```json
{
  "paciente_id": 1,
  "objetivo_id": 1,
  "actividad_id": 1,
  "especialidad_id": 2,
  "firma_electronica": "Firma del Dr. Daniel",
  "fecha_hora": "2026-04-20 14:00:00",
  "resultados": [
    { "respuesta_id": 1, "marcado": true, "notas_libres": "Mejora notable" }
  ]
}
```

---

## 📋 Formularios clínicos heredados

> Reemplazados funcionalmente por las rutas del bloque 4a; se conservan sin cambios hasta autorizar su retiro (D9).

Todos requieren autenticación. Los modelos correspondientes auditan create/update/delete y tienen `SoftDeletes`.

| Método | Ruta | Notas |
|--------|------|-------|
| `GET`  `POST` | `/api/historias-ingreso`        | Anamnesis y antecedentes (índice en `paciente_id`). |
| `GET`  `POST` | `/api/consentimientos`          | Estado: `Pendiente / Firmado / Rechazado`. Firmante cifrado. |
| `GET`  `POST` | `/api/ordenes-medicas`          | Remisiones. |
| `GET`  `POST` | `/api/consultas-especialistas`  | Diagnóstico, escala EEAG, firma cifrada. |
| `GET`  `POST` | `/api/escalas-weefim`           | El backend calcula `puntaje_total` y `porcentaje_funcionalidad`. |

### `POST /api/escalas-weefim`
```json
{
  "paciente_id": 1,
  "fecha_evaluacion": "2026-05-20",
  "subtotal_autocuidado": 40,
  "subtotal_movilidad": 30,
  "subtotal_cognicion": 35
}
```

### `POST /api/consentimientos`
```json
{
  "paciente_id": 1,
  "tipo_consentimiento": "Tratamiento",
  "estado": "Firmado",
  "firmado_por_representante": false,
  "nombre_firmante": "Juan Pérez",
  "documento_firmante": "1020304050",
  "fecha_firma": "2026-05-20"
}
```

### `POST /api/consultas-especialistas`
```json
{
  "paciente_id": 1,
  "especialidad_id": 3,
  "motivo_consulta": "...",
  "examen_mental": "...",
  "diagnostico": "F32.0",
  "concepto": "...",
  "escala_eeag": "75",
  "firma_electronica": "..."
}
```

---

## Dashboard y auditoría

| Método | Ruta | Acceso |
|--------|------|--------|
| `GET` | `/api/dashboard/metrics` | Cualquier usuario con sesión. Solo incluye los bloques de los módulos que el usuario puede ver (`usuarios`, `pacientes`, `agenda`, `terapias`, `seguridad`) |
| `GET` | `/api/auditoria` | `auditoria.ver`. Paginado. Filtros: `usuario_id`, `accion`, `recurso`, `registro_id`, `paciente_id`, `desde`, `hasta`, `por_pagina` (máx. 100) |

La auditoría (`auditoria_cambios`) es **append-only**:
- Eloquent impide editar o borrar registros, y `php artisan auditoria:proteger` agrega triggers en la base de datos.
- Se registran: altas, ediciones, bajas, inicios y cierres de sesión, ingresos fallidos, bloqueos de cuenta y lecturas de datos clínicos (`CONSULTAR`). La propia consulta de la auditoría también queda registrada.
- El campo `detalles` guarda **nombres** de campos y solo los valores de una lista blanca (estados, ids, banderas). Nunca guarda datos personales ni hashes.

---

## RBAC (permisos por rol)

- Cada ruta declara su permiso con el middleware `permiso:a,b`, que exige al menos uno de los listados. Una prueba estructural (`RbacTest`) falla si aparece una ruta sin permiso ni excepción documentada.
- Catálogo de permisos y roles base: `app/Support/CatalogoPermisos.php`. La matriz completa está en `documentation/07-roles-permisos.md`.
- `Superadmin` administra (usuarios, roles, parámetros, catálogos, auditoría) y **no** lee datos clínicos. `Administrador` no tiene acceso total.
- Ningún usuario puede asignar permisos administrativos que no tenga, ni quitarse a sí mismo el rol, ni dejar el sistema sin gestor de roles.

---

## Códigos de respuesta

| Código | Cuándo |
|--------|--------|
| `200` / `201` | OK / creado |
| `401` | Sin sesión, sesión vencida o inactiva, cuenta desactivada o vencida |
| `403` | Sin permiso, o con cambio de clave pendiente |
| `404` | Recurso no encontrado (solo después de autorizar) |
| `409` | Conflicto (p. ej. paciente duplicado, segundo ingreso, episodio ya abierto, consentimiento vigente) |
| `422` | Validación o regla de negocio (`code: regla_negocio`) |
| `429` | Límite de peticiones (login, OTP y operaciones pesadas) |

---

## Datos de desarrollo

```bash
php artisan migrate:fresh --seed
```

- **Superadmin:** se crea con `SUPERADMIN_EMAIL` y `SUPERADMIN_PASSWORD`, y debe cambiar la clave al primer ingreso.
- **Cuenta temporal de acceso total (opcional):** se crea con `SUPERADMIN_TEMP_*` y vence a los N días. Hay que retirarla antes de operar con datos reales.
- **Usuario demo (solo local):** con `SEED_DEMO_USERS=true` se crea un usuario ficticio con clave aleatoria, que se muestra una vez en la consola.

---

## 📌 Roadmap pendiente
Ver [ReadmeTareas.md](ReadmeTareas.md) para los items priorizados restantes (M3 PDFs masivos, M9 carga masiva, M10 reportes ZIP, etc.).

---

## 🆕 Changelog reciente (Preproduccion)

**Sprint actual — Especialidades, terapias múltiples y formato F-GDG-020**

- ✅ **Especialidades CRUD admin** — nuevo `EspecialidadController` + permiso `especialidades.gestionar`. Endpoints: `POST/GET/PUT/DELETE /api/especialidades/{id}`. El borrado se bloquea con 409 si la especialidad tiene profesionales o citas asociadas.
- ✅ **Múltiples terapias por paciente/día** — se removió el bloqueo `"Ya existe una terapia para este paciente hoy"` en `TerapiaController@store`. El formato F-GDG-020 admite varias sesiones diarias (psicología, fonoaudiología, fisio, T.O. en distintas horas). Se acepta `fecha_hora` opcional para registros retroactivos.
- ✅ **Citas mejoradas** — `GET /api/citas` con filtros, validación de colisión médico+hora (422), y `POST /api/citas/batch` para agendar varias terapias del paciente en un solo request.
- ✅ **PDF rediseñado** — `resources/views/pdf/historia_clinica.blade.php` ahora replica el formato oficial **F-GDG-020 EVOLUCIÓN DE PACIENTE** (Recepción + tabla Fecha/Hora/Área/Atención con firma por evolución).
- ✅ **Especialidades nuevas en seeder** — `Psicologia` y `Visioterapia` (además de Fisioterapia, Fonoaudiología y Terapia Ocupacional).
- ✅ **Documentación API** — la UI Scalar (`/docs`) refleja automáticamente los nuevos endpoints (auto-detectados por Scramble desde rutas + FormRequests + Resources).
