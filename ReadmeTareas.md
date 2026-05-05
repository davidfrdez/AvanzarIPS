# Roadmap — Avanzar IPS API

> Documento vivo de tareas pendientes del backend. Describe **qué cambiar, dónde, por qué y en qué orden**. Cada ítem se implementa solo tras aprobación explícita.

---

## Contexto

API REST en **Laravel 13 / PHP 8.4** para Historia Clínica Electrónica (HCE) en Colombia. Sujeta a:

- **Ley 2015** — HCE inmodificable y trazable.
- **Ley 1581** — Protección de Datos Personales.

**Patrón arquitectónico obligatorio en módulos nuevos:**

```
Store<X>Request → <X>DTO → <X>ServiceInterface → <X>Service → <X>Resource
```

Referencia: la cadena ya implementada en `Paciente`. Replicar el mismo flujo en cada módulo nuevo.

---

## Estado actual (mayo 2026)

### ✅ Implementado en los últimos sprints

- **Alta clínica de pacientes** — columna `esta_activo`, `PUT /pacientes/{id}/alta`, `PUT /pacientes/{id}/reactivar`, filtro `?estado=activos|inactivos|todos`. `DELETE` ahora desactiva (no borra).
- **Cupo mensual de terapias** — `GET /pacientes/{id}/balance-horas?mes=YYYY-MM`. `POST /terapias` rechaza con 422 si `terapias_mes >= citas_mes`.
- **Registro retroactivo** — `fecha_hora` opcional en `POST /terapias`. Si es anterior a hoy → requiere permiso `terapias.retroactivo` (sino 403).
- **Bloqueo por franja horaria** — un paciente no puede tener dos terapias en la misma hora HH:00–HH:59. Índice único (`fecha_hora_franja`) como segunda línea de defensa.
- **Carga masiva de pacientes** vía Excel (M9 cerrado).
- **CRUD de Especialidades + citas batch** (formato F-GDG-020).
- **Rate limit en login** (C10).

### 🟡 Parcialmente implementado

- **RBAC** — los slugs existen y `User::tienePermiso()` funciona, pero el rol `Médico` no está restringido server-side a sus pacientes. Hoy puede crear citas/terapias para cualquier paciente vía Postman. → S1.2.
- **Descarga ZIP** — solo cliente-side en frontend (tope FE de 20). Falta endpoint server-side. → S1.3.
- **Auditoría** — trait aplicado a `Paciente`, `User`, `Cita`, `Terapia`. Falta en `ConsentimientoLegal`, `HistoriaClinicaIngreso`, `OrdenMedica`, `ConsultaEspecialista`, `EscalaWeefim`, `ResultadoTerapia`. Falta capturar IP/User-Agent.

### ❌ Pendiente — ver sprints siguientes

---

## 🔴 Sprint 1 — Pre-demo presencial (BLOQUEANTE)

Lo mínimo que debe estar listo antes de la reunión con Andrés y los médicos.

### S1.1 — Seeders oficiales de roles (CL-5 + CL-6)

- **Por qué:** la transcripción del cliente exige roles `Recepción` y `Coordinador/Supervisor`. Hoy `UsersManagement` deduce el rol por `rol_id===1?ADMIN:rol_id===2?MÉDICO:RECEPCIÓN`. Frágil — cualquier seeder que cambie ids rompe el frontend.
- **Archivos:** `database/seeders/RolesSeeder.php`, `PermisosSeeder.php`, `PermisoRolSeeder.php`.
- **Acción:**
  1. Roles canónicos finales: `Administrador`, `Coordinador`, `Médico`, `Terapeuta`, `Recepción`, `Auditor`.
  2. Matriz de permisos:
     - **Recepción:** `pacientes.crear`, `pacientes.buscar`, `pacientes.editar_admin`, `agenda.crear`, `agenda.ver`, `usuarios.ver`. **No** clínicos (`terapias.*`, `consultas.*`).
     - **Coordinador:** `dashboards.ver`, `historial.ver`, `datos.exportar`, `reportes.generar-zip`, `reportes.estado_mensual`, `auditoria.ver`, `terapias.exceder_cupo`.
     - **Médico:** `agenda.ver`, `agenda.crear` (solo sus pacientes), `terapias.registrar`, `terapias.firmar`, `historial.ver` (sus pacientes).
     - **Terapeuta:** subset del Médico, sin `terapias.firmar` (pendiente confirmar con cliente).
     - **Auditor:** `auditoria.ver`, `historial.ver` (read-only, sin escritura).
  3. Seeder idempotente — `php artisan db:seed --class=RolesSeeder` debe correr múltiples veces sin duplicar (`firstOrCreate` por slug).
  4. Documentar matriz en `docs/RBAC_MATRIX.md`.
- **Verificación:** login con cada rol → menú filtra correctamente. Recepción no ve `/api/terapias`. Coordinador no puede crear pacientes.

### S1.2 — RBAC server-side: Médico solo ve/agenda sus pacientes (CL-9b)

- **Por qué:** el filtro vive solo en frontend. Un médico técnicamente avispado puede llamar `POST /citas` con cualquier `paciente_id` desde Postman y pasaría.
- **Archivos:** `StoreCitaRequest.php`, futuro `StoreTerapiaRequest.php`, `PacienteController.php`, `CitaController.php`, `app/Policies/PacientePolicy.php` (nuevo).
- **Acción:**
  1. **`StoreCitaRequest@authorize()`**: si `auth()->user()->rol === 'Médico'`, validar que existe ≥1 cita previa entre `paciente_id` (payload) y `medico_id` = `auth()->id()`. Si no → `false` → 403.
  2. **`StoreTerapiaRequest@authorize()`** (cuando se cree A1): mismo check.
  3. **`GET /pacientes`**: si rol = Médico, filtrar a `whereHas('citas', fn($q) => $q->where('medico_id', auth()->id()))`.
  4. **`GET /citas`**: si rol = Médico, ignorar `medico_id` del query y forzar `auth()->id()`.
  5. **`PacientePolicy@view`**: Admin/Coordinador/Recepción → `true`. Médico → `Paciente::whereHas('citas', fn($q) => $q->where('medico_id', $user->id))->where('id', $paciente->id)->exists()`.
  6. Registrar policy en `AuthServiceProvider`.
- **Verificación (4 tests):**
  - Médico ve sus pacientes en `GET /pacientes`.
  - Médico recibe 403 al hacer `GET /pacientes/{id_ajeno}`.
  - Médico recibe 403 al hacer `POST /citas` con paciente sin cita previa.
  - Recepción/Admin ven todos.

### S1.3 — Endpoint server-side de descarga ZIP (M10 con tope)

- **Por qué:** hoy el frontend arma el ZIP cliente-side con `JSZip`, descargando 20 PDFs en paralelo. Bloquea el navegador y satura el server. El cliente pidió explícitamente “lotes de 10–20 para no bloquear los equipos de la clínica”.
- **Archivos nuevos:** `app/Http/Controllers/ReporteController.php`, `app/Http/Requests/StoreReporteZipRequest.php`, `app/Services/ReporteZipService.php`.
- **Acción:**
  1. `POST /reportes/generar-zip` con body `{ paciente_ids: int[] }`.
  2. Validación: `paciente_ids` array, `min:1`, `max:20`, cada elemento `exists:pacientes,id`.
  3. Reusar lógica de `PdfController::descargarHistoria` o extraer a `PdfService`.
  4. `ZipArchive` nativo de PHP. Storage: `storage/app/exports/zip/{uuid}.zip`. Stream directo (response) o signed URL temporal.
  5. **Auditoría obligatoria (Ley 2015):** cada PDF dispara `AccionAuditoria::CONSULTAR` por paciente.
  6. Permiso requerido: `reportes.generar-zip`.
- **Verificación:** 21 IDs → 422 con mensaje claro. 20 IDs → 200 + ZIP válido. Auditoría tiene N filas (una por paciente).

---

## 🟠 Sprint 2 — Post-demo (refinamientos del cliente)

Ítems que el cliente probablemente confirme/priorice tras la demo.

### S2.1 — Tipos de consulta diferenciados (CL-4)

- **Por qué:** la transcripción exige forms y flujos distintos para psiquiatría, medicina general y terapias continuas (motivo de consulta, examen mental, etc.).
- **Acción:**
  1. Nuevo Enum `app/Enums/TipoConsulta.php`: `PSIQUIATRIA`, `MEDICINA_GENERAL`, `TERAPIA_CONTINUA`, `EVALUACION_INICIAL`.
  2. Migración: añadir columna `tipo_consulta` a `consultas_especialistas`.
  3. **`StoreConsultaEspecialistaRequest`** con reglas condicionales por `tipo_consulta`:
     - PSIQUIATRIA → `examen_mental` y `escala_eeag` requeridos.
     - MEDICINA_GENERAL → `motivo_consulta`, `diagnostico`, `plan_tratamiento` requeridos.
     - TERAPIA_CONTINUA → mantener flujo actual.
  4. Endpoint `GET /consultas-especialistas/plantillas/{tipo}` que devuelve qué campos espera cada tipo (el frontend lo usa para renderizar dinámicamente).
  5. Considerar añadir `tipo_consulta` también a `citas` para marcarlo desde el agendamiento.
- **Verificación:** test por tipo → 422 cuando faltan campos específicos.

### S2.2 — PDF Estado Mensual del paciente (CL-7)

- **Por qué:** el cliente pidió explícitamente la descarga del “estado mensual” del paciente, separada de la HC completa.
- **Acción:**
  1. `GET /pacientes/{id}/estado-mensual?mes=YYYY-MM` → devuelve PDF.
  2. Contenido: datos administrativos + balance de horas (S1 del backlog ya hecho) + terapias del mes con resultados + citas asistidas/inasistidas + observaciones del coordinador + firma.
  3. `app/Services/EstadoMensualService.php` (final, strict_types).
  4. Reusar `barryvdh/laravel-dompdf` ya instalado (mismo patrón que `PdfController::descargarHistoria`).
  5. Permiso: `reportes.estado_mensual` (Coordinador, Admin, Médico tratante).
  6. **Auditoría obligatoria:** emitir `AccionAuditoria::CONSULTAR` (Ley 2015).

### S2.3 — Filtros analíticos en reportes (CL-8)

- **Por qué:** la transcripción exige filtros por fecha, especialidad, mes, día y horas.
- **Acción:**
  1. **`GET /dashboard/metrics`**: aceptar `?desde=&hasta=&especialidad_id=&medico_id=`.
  2. **Nuevo `GET /reportes/terapias`** con filtros: `desde`, `hasta`, `especialidad_id`, `medico_id`, `paciente_id`, `min_horas`, `max_horas`, `estado_paciente`. Listado paginado con totales.
  3. **Nuevo `GET /reportes/citas`** con filtros equivalentes + `estado` (programada/asistida/no_asistio).
  4. Estandarizar formato de paginación (`meta`/`links` Laravel) — exponerlo en Resources nuevos.

### S2.4 — Cambio de contraseña autenticado (CL-Aux1)

- **Por qué:** el menú del header del frontend redirige a `/forgot-password` (envía código por correo) porque no existe endpoint propio. Awkward para un usuario ya logueado.
- **Acción:**
  1. `POST /auth/change-password` (auth:sanctum, `throttle:5,1`).
  2. Body: `{ password_actual, password, password_confirmation }`.
  3. Validar `Hash::check($password_actual, $user->password)` → 422 si falla.
  4. Reglas de complejidad iguales al reset (min 8, mixed case, número, símbolo — definir con cliente).
  5. `password !== password_actual`.
  6. `$user->password = Hash::make($nueva); $user->save()` (con `save()` para disparar trait `Auditable`, mismo patrón que C11).
  7. Revocar otros tokens excepto el actual: `$user->tokens()->where('id', '!=', $request->user()->currentAccessToken()->id)->delete()`.
  8. Auditar `AccionAuditoria::CAMBIO_CREDENCIAL` (crear el enum si no existe).

---

## 🟡 Sprint 3 — Pre-producción (CL-10)

Antes de exponer a internet con datos reales de pacientes.

### S3.1 — Seguridad básica

- **CORS** (`config/cors.php` nuevo, restringido a dominios FE).
- **Security headers** — middleware nuevo `SecurityHeaders`: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Strict-Transport-Security` (HSTS), `Content-Security-Policy` mínimo.
- **`.env.production`**: `APP_DEBUG=false`, `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true`, `SANCTUM_STATEFUL_DOMAINS` con dominio real.

### S3.2 — Compliance HCE (Ley 2015 / Ley 1581)

| # | Tarea | Impacto |
|---|---|---|
| C3 | `SoftDeletes` en `User`, `Terapia`, `HistoriaClinicaIngreso`, `ConsentimientoLegal`, `OrdenMedica`, `ConsultaEspecialista`, `EscalaWeefim`, `ResultadoTerapia` | Ley 2015 prohíbe borrado físico |
| C4 | `AuditoriaCambio` inmodificable — hooks `updating()`/`deleting()` lanzan excepción | Ley 2015 append-only |
| C5 | Aplicar trait `Auditable` a 6 modelos clínicos faltantes + capturar `IP`/`User-Agent` | Ley 2015 |
| C6 | Auditar `AccionAuditoria::CONSULTAR` en `show`/`exportar-historia` | Ley 2015 — leer también se traza |
| C8 | Encriptación firmas — mover a cast `protected $casts = ['firma_electronica' => 'encrypted']` | Ley 1581 |
| C9 | Encriptación PII — antecedentes, anamnesis, datos firmante. Decidir columnas exactas (ver Decisiones pendientes #1) | Ley 1581 |
| C12 | `authorize()` en controllers clínicos (`Terapia`, `Consentimiento`, `OrdenMedica`, etc.) que hoy no validan permisos | Bloqueante — cualquier user autenticado puede leer/escribir HC ajena |

### S3.3 — Infraestructura producción

- **Queue driver** (database o Redis) + `supervisor` para `php artisan queue:work`.
- **Backup BD diario** con retención (definir días con cliente, idealmente off-site).
- **SSL/TLS** obligatorio. HTTPS-only.
- **Health check** `GET /api/health` (B6) — no autenticado, expone solo estado DB/cache/queue.
- **Versionado API** `/api/v1/...` (A7) — anidar todas las rutas en `Route::prefix('v1')`.

---

## 🟢 Backlog técnico (calidad y escalabilidad)

| ID | Item | Notas |
|---|---|---|
| A1 | Adelgazar Controllers gordos (Terapia, EscalaWeefim, HistoriaClinicaIngreso, OrdenMedica, ConsentimientoLegal, ConsultaEspecialista) → Service Layer | Patrón obligatorio |
| A2 | API Resources faltantes — **CitaResource crítico**: hoy `c.medico` viene con `nombre` único, paciente con `nombres/apellidos`, frontend tropieza | Estandarizar |
| A3 | Strict types + DTOs en `AuthService`, `UserService`, `CitaService` | Patrón obligatorio |
| A4 | `authorize()` real en `StoreUserRequest`, `StoreCitaRequest`, `LoginRequest` (login se queda público) | |
| A5 | Enums: `EstadoConsentimiento`, `TipoConsentimiento`, `EstadoCita`, `OrigenEnfermedad`, `Pronostico` + `TipoConsulta` (S2.1) | |
| A6 | Catálogos maestros — tablas `eps`, `regimenes_salud`, `parentescos` con FKs | Validación referencial |
| A8 | Índices BD en `citas.programada_para`, `citas.medico_id`, `terapias.fecha_hora`, `auditoria_cambios.(nombre_tabla, registro_id)` | Performance |
| A9 | Resolver inconsistencia tabla `users` vs `usuarios` | Hoy es `usuarios` por config explícita en User.php |
| M3 | Job batch de PDFs (`Bus::batch` chunks 50) para volúmenes grandes | Para >20 pacientes |
| M4 | Firma digital real en `ConsentimientoLegal` (cifrada + hash sha256) | |
| M5 | Notificaciones / Mailables: cita agendada al paciente con `.ics`, recordatorio 24h | |
| M7 | Suite de tests Feature: Auth, RBAC, Auditoría, SoftDeletes, encriptación, flujos críticos | |
| M8 | OpenAPI / Swagger — `dedoc/scramble` ya instalado, solo falta anotar endpoints | |
| B1 | Larastan/PHPStan nivel 8 en CI | |
| B2 | Laravel Pint + pre-commit hook | |
| B3 | Seeders completos (S1.1 cubre Roles/Permisos; faltan EPS, Regímenes, Parentescos, admin inicial) | |
| B4 | Factories para tests — `PacienteFactory` ya existe (commit reciente). Faltan `User`, `Cita`, `Terapia`, formatos clínicos | |

---

## 📌 Decisiones pendientes (input antes de ejecutar)

1. **Encriptación PII paciente:** ¿qué columnas exactas cifrar? Cifrar `cedula` rompe búsqueda. Alternativa: hash determinístico para búsqueda + cifrado para presentación.
2. **Inmutabilidad `ConsentimientoLegal` firmado:** ¿se anula con motivo registrado o queda totalmente bloqueado?
3. **Catálogo EPS:** lista oficial ADRES como seeder, o entrada libre con autocompletado.
4. **Versionado API:** ¿migrar todo a `/api/v1` ahora o mantener URLs actuales y prefijar solo nuevos?
5. **Storage PDFs masivos:** local (`storage/app/`), S3, o NFS compartido.
6. **Driver queue producción:** database, Redis, SQS.
7. **Política de retención auditoría:** Ley 2015 sugiere mínimo 15 años para HCE — confirmar con cliente.
8. **Reglas de complejidad de password:** definir con cliente (mínimo 8/10/12, mixed case obligatorio, etc.).

---

## 📝 Notas y convenciones

- **Patrón obligatorio en módulos nuevos:** `Store<X>Request → <X>DTO → <X>ServiceInterface → <X>Service → <X>Resource`. Referencia: cadena ya implementada en `Paciente`.
- **Nunca editar migraciones aplicadas** — siempre crear nuevas para añadir columnas, índices o `softDeletes`.
- **Cumplimiento legal no es opcional** — los ítems de Ley 2015 / Ley 1581 (Sprint 3.2) son **bloqueantes** para operar con datos reales en Colombia.
- **Cada Pull Request debe incluir tests** que cubran el cambio (Feature para endpoints, Unit para lógica de DTO/Service).
- **Auditoría:** cualquier cambio en modelo crítico debe disparar el trait `Auditable`. Si usas `update()` masivo (que evita eventos del modelo), agregar la fila manualmente.

---

## Histórico de sprints completados

- **Mayo 2026 (sprint 0):** alta clínica, balance de horas, registro retroactivo, bloqueo franja horaria, DELETE → desactivar.
- **Abril 2026:** carga masiva pacientes vía Excel (M9), CRUD Especialidades, citas batch.
- **Marzo 2026:** rate limit login (C10), password reset con código, base inicial del API.
