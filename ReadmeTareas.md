# Roadmap código — Avanzar IPS API

> Documento vivo de tareas **de código** del backend. Describe **qué cambiar, dónde, por qué y en qué orden**. Cada ítem se implementa solo tras aprobación explícita.
>
> Para tareas de servidor / infraestructura (CORS, SSL, backups, drivers de cola, storage) ver **`ReadmeServidor.md`**.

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

> Lo ya entregado se consolida en **Histórico de sprints completados** al final del documento. Esta sección solo enumera lo que sigue abierto.

### 🟡 Parcialmente implementado

- **RBAC del Médico** — `GET /terapias?mine=true` ya existe (opt-in). Pero **falta enforcement obligatorio**: `StoreCitaRequest@authorize()` y `GET /pacientes` siguen permitiendo a un médico crear/ver pacientes ajenos. → S1.2.
- **Descarga ZIP** — solo cliente-side en frontend (tope FE de 20). Falta endpoint server-side. → S1.3.
- **Roles** — `Administrador`, `Medico`, `Coordinador`, `Recepcionista` ya están en seeder. Falta `Auditor` (read-only sobre auditoría) si se confirma con cliente.
- **Auditoría** — trait aplicado a `Paciente`, `User`, `Cita`, `Terapia`. Falta en `ConsentimientoLegal`, `HistoriaClinicaIngreso`, `OrdenMedica`, `ConsultaEspecialista`, `EscalaWeefim`, `ResultadoTerapia`. Falta capturar IP/User-Agent.

### ❌ Pendiente — ver sprints siguientes

---

## ✅ Sprint 0.5 — Objetivos ligados a Especialidad (COMPLETADO)

> Implementado y verificado el 2026-05-05. **8/8 tests ✓** en `tests/Feature/ObjetivoEspecialidadTest.php`. Spec completa abajo como referencia para el frontend.

> Estas tareas las requiere el frontend para que el médico solo vea los objetivos de su especialidad al registrar una terapia. El frontend ya está implementado y espera exactamente esta interfaz del API.

### S0.5-A — Migración: columna `especialidad_id` en `objetivos`

- **Archivo nuevo:** `database/migrations/2026_05_05_000001_add_especialidad_id_to_objetivos_table.php`
- **Acción:** agregar columna FK nullable `especialidad_id` referenciando `especialidades.id` con `nullOnDelete()`.
- **Código exacto:**
  ```php
  Schema::table('objetivos', function (Blueprint $table): void {
      $table->foreignId('especialidad_id')
          ->nullable()
          ->after('descripcion')
          ->constrained('especialidades')
          ->nullOnDelete();
  });
  ```
- **Semántica:** `especialidad_id = null` significa "objetivo general, visible para todos". Con valor = solo lo ven los médicos de esa especialidad.
- **Ejecutar:** `php artisan migrate` después de crear el archivo.

### S0.5-B — Modelo `Objetivo`

- **Archivo:** `app/Models/Objetivo.php`
- **Acciones:**
  1. Agregar `'especialidad_id'` al array `$fillable`.
  2. Agregar relación:
     ```php
     use Illuminate\Database\Eloquent\Relations\BelongsTo;

     public function especialidad(): BelongsTo
     {
         return $this->belongsTo(Especialidad::class);
     }
     ```

### S0.5-C — `ObjetivoResource`: exponer especialidad en la respuesta

- **Archivo:** `app/Http/Resources/ObjetivoResource.php`
- **Agregar** en `toArray()`:
  ```php
  'especialidad_id' => $this->especialidad_id,
  'especialidad'    => $this->whenLoaded('especialidad', fn () => [
      'id'     => $this->especialidad->id,
      'nombre' => $this->especialidad->nombre,
  ]),
  ```

### S0.5-D — `ArbolClinicoService`: filtrado por especialidad

- **Archivo:** `app/Services/ArbolClinicoService.php`
- **Cambio 1 — `arbolCompleto()`:** aceptar `?int $especialidadId = null` y filtrar:
  ```php
  public function arbolCompleto(?int $especialidadId = null): Collection
  {
      return Objetivo::with('especialidad', 'actividades.respuestas')
          ->when($especialidadId !== null, fn ($q) => $q->where('especialidad_id', $especialidadId))
          ->orderBy('nombre')
          ->get();
  }
  ```
- **Cambio 2 — `crearObjetivo()`:** guardar `especialidad_id`:
  ```php
  'especialidad_id' => isset($data['especialidad_id']) ? (int) $data['especialidad_id'] : null,
  ```
- **Cambio 3 — `actualizarObjetivo()`:** permitir actualizar `especialidad_id` (incluyendo a `null` para quitar especialidad):
  ```php
  if (array_key_exists('especialidad_id', $data)) {
      $campos['especialidad_id'] = $data['especialidad_id'] !== null
          ? (int) $data['especialidad_id']
          : null;
  }
  ```

### S0.5-E — `ObjetivoController`: aceptar `?especialidad_id` como query param

- **Archivo:** `app/Http/Controllers/ObjetivoController.php`
- **Agregar import:** `use Illuminate\Http\Request;`
- **Cambiar firma de `index()`:**
  ```php
  public function index(Request $request): AnonymousResourceCollection
  {
      $especialidadId = $request->query('especialidad_id')
          ? (int) $request->query('especialidad_id')
          : null;

      return ObjetivoResource::collection(
          $this->arbol->arbolCompleto($especialidadId)
      );
  }
  ```
- **Resultado:** `GET /api/objetivos?especialidad_id=3` devuelve solo los objetivos de la especialidad 3.

### S0.5-F — Validación en `StoreObjetivoRequest` y `UpdateObjetivoRequest`

- **Archivos:** `app/Http/Requests/StoreObjetivoRequest.php` y `UpdateObjetivoRequest.php`
- **Agregar a `rules()`** en ambos:
  ```php
  'especialidad_id' => ['nullable', 'integer', 'exists:especialidades,id'],
  ```

### Verificación end-to-end

1. `GET /api/objetivos` → devuelve todos (sin filtro, para admin).
2. `GET /api/objetivos?especialidad_id=2` → solo objetivos de especialidad 2.
3. `POST /api/objetivos` con `{ "nombre": "Marcha", "especialidad_id": 2 }` → crea el objetivo vinculado.
4. `GET /api/objetivos?especialidad_id=99` → array vacío (sin error).
5. Médico con `especialidad_id=2` abre el modal de terapia → solo ve objetivos de Fisioterapia.

---

## 🔴 Sprint 1 — Pre-demo presencial (BLOQUEANTE)

Lo mínimo que debe estar listo antes de la reunión con Andrés y los médicos.

### S1.1 — Completar matriz de roles (Coordinador + Auditor)

- **Estado:** `Administrador`, `Medico`, `Coordinador`, `Recepcionista` ya están en `RolesSeeder`. **Falta** rol `Auditor` y revisar si Coordinador tiene los permisos correctos según la transcripción.
- **Archivos:** `database/seeders/RolesSeeder.php`, `PermisoRolSeeder.php`, `PermisosSeeder.php`.
- **Acción:**
  1. Añadir rol `Auditor` al `RolesSeeder` (read-only sobre auditoría e historial).
  2. Verificar/ajustar permisos de **Coordinador**: `dashboards.ver`, `historial.ver`, `datos.exportar`, `reportes.generar-zip`, `reportes.estado_mensual` (cuando exista), `auditoria.ver`, `terapias.exceder_cupo` (cuando exista).
  3. Permisos de **Auditor**: `auditoria.ver`, `historial.ver` (read-only, sin write).
  4. Confirmar con cliente si quiere distinción entre `Medico` y `Terapeuta` o se queda con `Medico`.
  5. Documentar matriz en `docs/RBAC_MATRIX.md` para que el frontend la consuma.
- **Verificación:** login con cada rol → menú y endpoints filtran correctamente.

### S1.2 — RBAC server-side OBLIGATORIO para Médico (CL-9b)

- **Estado:** `GET /terapias?mine=true` ya existe pero es opt-in. Un médico que llame `GET /terapias` sin parámetro o `POST /citas` con paciente ajeno **sigue pudiéndolo hacer** desde Postman.
- **Por qué:** el filtro de pacientes en el frontend solo es UX; sin enforcement server-side cualquier médico puede crear citas/terapias para pacientes ajenos.
- **Archivos:** `StoreCitaRequest.php`, futuro `StoreTerapiaRequest.php`, `PacienteController.php`, `CitaController.php`, `TerapiaController.php`, `app/Policies/PacientePolicy.php` (nuevo).
- **Acción:**
  1. **`StoreCitaRequest@authorize()`**: si rol = Médico, validar que existe ≥1 cita previa entre `paciente_id` (payload) y `medico_id` = `auth()->id()`. Si no → `false` → 403. Excepción: la primera cita la crea Recepción/Admin.
  2. **`StoreTerapiaRequest@authorize()`** (cuando se cree con A1): mismo check sobre paciente.
  3. **`GET /pacientes`** — si rol = Médico, **forzar** filtro `whereHas('citas', fn($q) => $q->where('medico_id', auth()->id()))`. No depender del query param.
  4. **`GET /citas`** — si rol = Médico, **forzar** `medico_id = auth()->id()` (ignorar el del query).
  5. **`GET /terapias`** — si rol = Médico, **forzar** `?mine=true` por defecto (hoy es opt-in).
  6. **`PacientePolicy@view`**: Admin/Coordinador/Recepcionista/Auditor → `true`. Médico → solo si tiene cita previa.
  7. Registrar policy en `AuthServiceProvider`.
- **Verificación (5 tests):**
  - Médico A ve solo sus pacientes en `GET /pacientes` (no los de B).
  - Médico A recibe 403 al `GET /pacientes/{id_de_B}`.
  - Médico A recibe 403 al `POST /citas` con paciente sin cita previa.
  - Médico A recibe 403 al `POST /terapias` con paciente ajeno.
  - Recepcionista/Admin/Coordinador siguen viendo a todos.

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

### S3.1 — Security headers (middleware)

- Middleware nuevo `app/Http/Middleware/SecurityHeaders.php` con headers obligatorios en cada response:
  - `X-Frame-Options: DENY`
  - `X-Content-Type-Options: nosniff`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Strict-Transport-Security` (HSTS, una vez activo HTTPS)
  - `Content-Security-Policy` mínimo
- Registrar en `bootstrap/app.php` como middleware global.

> CORS, `.env.production`, SSL, backups y drivers de cola viven en **`ReadmeServidor.md`**.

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

### S3.3 — Health check + versionado API

- **Health check `GET /api/health` (B6)** — endpoint no autenticado que devuelve estado de DB / cache / queue. Útil para uptime monitors externos. Implementar en `HealthController` con respuesta JSON ligera.
- **Versionado API `/api/v1/...` (A7)** — anidar todas las rutas dentro de `Route::prefix('v1')`. Decidir si se migra todo de golpe o solo se prefijan rutas nuevas (ver Decisión #4).

> Queue driver + supervisor, backups y SSL son **infraestructura** → ver `ReadmeServidor.md`.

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
5. **Reglas de complejidad de password:** definir con cliente (mínimo 8/10/12, mixed case obligatorio, etc.).

> Decisiones de servidor (storage de PDFs, driver de cola, retención de backups, SMTP) viven en `ReadmeServidor.md`.

---

## 📝 Notas y convenciones

- **Patrón obligatorio en módulos nuevos:** `Store<X>Request → <X>DTO → <X>ServiceInterface → <X>Service → <X>Resource`. Referencia: cadena ya implementada en `Paciente`.
- **Nunca editar migraciones aplicadas** — siempre crear nuevas para añadir columnas, índices o `softDeletes`.
- **Cumplimiento legal no es opcional** — los ítems de Ley 2015 / Ley 1581 (Sprint 3.2) son **bloqueantes** para operar con datos reales en Colombia.
- **Cada Pull Request debe incluir tests** que cubran el cambio (Feature para endpoints, Unit para lógica de DTO/Service).
- **Auditoría:** cualquier cambio en modelo crítico debe disparar el trait `Auditable`. Si usas `update()` masivo (que evita eventos del modelo), agregar la fila manualmente.

---

## Histórico de sprints completados

- **Mayo 2026 (sprint 0.5):**
  - **Objetivos ligados a Especialidad** — migración `especialidad_id` en `objetivos`, modelo + relación, `ObjetivoResource` expone `especialidad_id` y objeto anidado, `ArbolClinicoService::arbolCompleto(?int $especialidadId)`, `GET /api/objetivos?especialidad_id=` filtra, validación en Store/UpdateObjetivoRequest. 8/8 tests ✓.
  - Rol **SuperAdmin** con bypass total (modo pruebas/demo) + `GET /api/auth/me` + flag `es_super_rol` en UserResource.
- **Mayo 2026 (sprint 0):**
  - Alta clínica, balance de horas, registro retroactivo, bloqueo franja horaria, `DELETE` → desactivar.
  - Rol Recepcionista + filtros de terapias (`?mine=true`, `?paciente_id=`).
  - `AuditoriaController` con permiso obligatorio.
  - Seeders demo de médicos (10) y pacientes (100).
  - Smoke test de 60 endpoints.
  - Fix migración `fecha_hora_franja` con `CONCAT` determinista (Hostinger).
- **Abril 2026:** carga masiva pacientes vía Excel (M9), CRUD Especialidades, citas batch.
- **Marzo 2026:** rate limit login (C10), password reset con código, base inicial del API.
