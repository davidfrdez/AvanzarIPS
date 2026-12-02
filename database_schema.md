# Esquema de base de datos — AvanzarIPS

> Generado automáticamente con `php artisan docs:esquema` el 2026-12-02, sobre sqlite, desde las migraciones (`database/migrations`).
> Los tipos son los del motor usado; en MySQL 8 pueden variar (p. ej. `varchar` → `varchar(255)`, `integer` → `bigint unsigned`).
> No editar a mano: regenerar tras cada migración. Se omiten tablas internas de Laravel (migrations, cache, cache_locks, jobs, job_batches, failed_jobs, sessions, password_reset_tokens).

Tablas: 65

## `actividades`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `objetivo_id` | integer | no |  | FK → `objetivos.id` (on delete cascade) |
| `nombre` | varchar | no |  |  |

## `activity_log`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `log_name` | varchar | sí |  |  |
| `description` | text | no |  |  |
| `subject_type` | varchar | sí |  |  |
| `subject_id` | integer | sí |  |  |
| `causer_type` | varchar | sí |  |  |
| `causer_id` | integer | sí |  |  |
| `properties` | text | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `event` | varchar | sí |  |  |
| `batch_uuid` | varchar | sí |  |  |

Índices: `(log_name)`, `(causer_type, causer_id)`, `(subject_type, subject_id)`

## `adjuntos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | sí |  | FK → `pacientes.id` (on delete restrict) |
| `propietario_type` | varchar | sí |  |  |
| `propietario_id` | integer | sí |  |  |
| `disco` | varchar | no |  |  |
| `ruta` | varchar | no |  |  |
| `nombre_original` | varchar | no |  |  |
| `mime` | varchar | no |  |  |
| `tamano` | integer | no |  |  |
| `hash` | varchar | no |  |  |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(propietario_type, propietario_id)`

## `areas_intervencion`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `codigo` | varchar | no |  | único |
| `nombre` | varchar | no |  | único |
| `orden` | integer | no | `0` |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `asignaciones`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `sesion_id` | integer | no |  | FK → `sesiones.id` (on delete restrict); único |
| `profesional_id` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `consultorio_id` | integer | sí |  | FK → `consultorios.id` (on delete restrict) |
| `grupo` | varchar | sí |  |  |
| `asignado_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(profesional_id)`

## `asignaciones_objetivos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `objetivo_id` | integer | no |  | FK → `objetivos.id` (on delete cascade) |
| `rol_id` | integer | sí |  | FK → `roles.id` (on delete cascade) |
| `usuario_id` | integer | sí |  | FK → `usuarios.id` (on delete cascade) |

## `auditoria_cambios`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `usuario_id` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `accion` | varchar | no |  |  |
| `nombre_tabla` | varchar | no |  |  |
| `registro_id` | integer | no |  |  |
| `detalles` | text | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `ip` | varchar | sí |  |  |
| `user_agent` | varchar | sí |  |  |
| `paciente_id` | integer | sí |  |  |

Índices: `(paciente_id)`, `(created_at)`, `(created_at)`, `(nombre_tabla, registro_id)`, `(nombre_tabla, registro_id)`, `(usuario_id)`

## `autorizaciones`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | no |  | FK → `episodios.id` (on delete restrict) |
| `eps_id` | integer | sí |  | FK → `eps.id` (on delete restrict) |
| `numero` | varchar | no |  |  |
| `horas_autorizadas` | integer | no |  |  |
| `cups` | varchar | sí |  |  |
| `vigencia_desde` | date | no |  |  |
| `vigencia_hasta` | date | no |  |  |
| `observaciones` | text | sí |  |  |
| `estado` | varchar | no | `activa` |  |
| `motivo_anulacion` | text | sí |  |  |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(episodio_id, estado, vigencia_desde, vigencia_hasta)`, `único (episodio_id, numero)`

## `canales_aprendizaje`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `nombre` | varchar | no |  | único |
| `descripcion` | text | sí |  |  |
| `orden` | integer | no | `0` |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `cie10`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `codigo` | varchar | no |  | único |
| `descripcion` | varchar | no |  |  |
| `sexo_aplica` | varchar | sí |  |  |
| `edad_minima` | integer | sí |  |  |
| `edad_maxima` | integer | sí |  |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(descripcion)`

## `citas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete cascade) |
| `medico_id` | integer | no |  | FK → `usuarios.id` (on delete cascade) |
| `especialidad_id` | integer | no |  | FK → `especialidades.id` |
| `programada_para` | datetime | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `deleted_at` | datetime | sí |  |  |

Índices: `(programada_para)`

## `citas_consulta`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | no |  | FK → `episodios.id` (on delete restrict) |
| `sede_id` | integer | sí |  | FK → `sedes.id` (on delete restrict) |
| `especialista_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `especialidad_id` | integer | sí |  | FK → `especialidades.id` (on delete restrict) |
| `fecha` | date | no |  |  |
| `hora_inicio` | time | no |  |  |
| `hora_fin` | time | no |  |  |
| `motivo` | varchar | sí |  |  |
| `estado` | varchar | no | `programada` |  |
| `motivo_estado` | text | sí |  |  |
| `confirmada_at` | datetime | sí |  |  |
| `reprogramada_de_id` | integer | sí |  | FK → `citas_consulta.id` (on delete restrict) |
| `hc_documento_id` | integer | sí |  | FK → `hc_documentos.id` (on delete restrict); único |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(especialista_id, fecha)`, `(fecha, sede_id, estado)`, `(paciente_id, fecha)`

## `consentimiento_plantillas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `codigo` | varchar | no |  | único |
| `nombre` | varchar | no |  |  |
| `servicio` | varchar | sí |  |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `consentimiento_versiones`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `plantilla_id` | integer | no |  | FK → `consentimiento_plantillas.id` (on delete restrict) |
| `version` | integer | no |  |  |
| `texto` | text | no |  |  |
| `texto_hash` | varchar | no |  |  |
| `estado` | varchar | no | `borrador` |  |
| `publicada_at` | datetime | sí |  |  |
| `publicada_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `único (plantilla_id, version)`

## `consentimientos_firmados`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | sí |  | FK → `episodios.id` (on delete restrict) |
| `version_id` | integer | no |  | FK → `consentimiento_versiones.id` (on delete restrict) |
| `texto_hash` | varchar | no |  |  |
| `estado` | varchar | no |  |  |
| `firmante_tipo` | varchar | no |  |  |
| `responsable_id` | integer | sí |  | FK → `responsables.id` (on delete restrict) |
| `firmante_nombre` | varchar | no |  |  |
| `firmante_documento` | varchar | sí |  |  |
| `firmante_parentesco` | varchar | sí |  |  |
| `firma_imagen` | text | sí |  |  |
| `observacion` | varchar | sí |  |  |
| `registrado_at` | datetime | no |  |  |
| `registrado_por` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `pdf_adjunto_id` | integer | sí |  | FK → `adjuntos.id` (on delete restrict) |
| `pdf_hash` | varchar | sí |  |  |
| `registro_hash` | varchar | no |  |  |
| `revocado_at` | datetime | sí |  |  |
| `motivo_revocacion` | varchar | sí |  |  |
| `revocado_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(paciente_id, estado)`

## `consentimientos_legales`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete cascade) |
| `tipo_consentimiento` | varchar | no |  |  |
| `estado` | varchar | no |  |  |
| `firmado_por_representante` | tinyint | no | `0` |  |
| `nombre_firmante` | varchar | sí |  |  |
| `documento_firmante` | varchar | sí |  |  |
| `fecha_firma` | date | no |  |  |
| `created_at` | datetime | sí |  |  |
| `deleted_at` | datetime | sí |  |  |

## `consultas_especialistas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete cascade) |
| `medico_id` | integer | no |  | FK → `usuarios.id` |
| `especialidad_id` | integer | no |  | FK → `especialidades.id` |
| `motivo_consulta` | text | no |  |  |
| `examen_mental` | text | sí |  |  |
| `diagnostico` | text | no |  |  |
| `concepto` | text | no |  |  |
| `escala_eeag` | varchar | sí |  |  |
| `firma_electronica` | text | no |  |  |
| `fecha_hora` | datetime | no |  |  |
| `created_at` | datetime | sí |  |  |
| `deleted_at` | datetime | sí |  |  |

## `consultorios`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `sede_id` | integer | no |  | FK → `sedes.id` (on delete restrict) |
| `nombre` | varchar | no |  |  |
| `capacidad_maxima` | integer | sí |  |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `único (sede_id, nombre)`

## `controles_consulta`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | no |  | FK → `episodios.id` (on delete restrict) |
| `cita_origen_id` | integer | no |  | FK → `citas_consulta.id` (on delete restrict); único |
| `especialista_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `fecha_sugerida` | date | no |  |  |
| `nota` | varchar | sí |  |  |
| `estado` | varchar | no | `pendiente` |  |
| `cita_agendada_id` | integer | sí |  | FK → `citas_consulta.id` (on delete restrict) |
| `motivo_descarte` | text | sí |  |  |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(estado, fecha_sugerida)`

## `cronogramas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | no |  | FK → `episodios.id` (on delete restrict) |
| `anio` | integer | no |  |  |
| `mes` | integer | no |  |  |
| `dias` | text | no |  |  |
| `hora_inicio` | time | no |  |  |
| `sesiones_por_dia` | integer | no |  |  |
| `observaciones` | text | sí |  |  |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(anio, mes)`, `único (episodio_id, anio, mes)`

## `documentos_ingreso`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `codigo` | varchar | no |  | único |
| `nombre` | varchar | no |  | único |
| `orden` | integer | no | `0` |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `episodios`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `ingreso_id` | integer | sí |  | FK → `ingresos.id` (on delete restrict) |
| `servicio` | varchar | no |  |  |
| `estado` | varchar | no | `activo` |  |
| `abierto_at` | datetime | no |  |  |
| `cerrado_at` | datetime | sí |  |  |
| `motivo_cierre` | varchar | sí |  |  |
| `origen_episodio_id` | integer | sí |  | FK → `episodios.id` (on delete restrict) |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `updated_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(paciente_id, servicio, estado)`

## `eps`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `nombre` | varchar | no |  | único |
| `codigo` | varchar | sí |  | único |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `escalas_aplicadas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `historia_clinica_id` | integer | no |  | FK → `historias_clinicas.id` (on delete restrict) |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | sí |  | FK → `episodios.id` (on delete restrict) |
| `tipo` | varchar | no |  |  |
| `fecha_aplicacion` | date | no |  |  |
| `puntajes` | text | no |  |  |
| `resultado` | text | no |  |  |
| `observaciones` | text | sí |  |  |
| `profesional_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `firmado_at` | datetime | no |  |  |
| `sello` | text | no |  |  |
| `firma_hash` | varchar | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(paciente_id, tipo, fecha_aplicacion)`

## `escalas_weefim`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete cascade) |
| `profesional_id` | integer | no |  | FK → `usuarios.id` |
| `fecha_evaluacion` | date | no |  |  |
| `subtotal_autocuidado` | integer | no |  |  |
| `subtotal_movilidad` | integer | no |  |  |
| `subtotal_cognicion` | integer | no |  |  |
| `puntaje_total` | integer | no |  |  |
| `porcentaje_funcionalidad` | numeric | no |  |  |
| `created_at` | datetime | sí |  |  |
| `deleted_at` | datetime | sí |  |  |

## `especialidades`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `nombre` | varchar | no |  | único |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `evolucion_objetivos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `evolucion_id` | integer | no |  | FK → `evoluciones.id` (on delete restrict) |
| `programa_objetivo_id` | integer | no |  | FK → `programa_objetivos.id` (on delete restrict) |
| `objetivo_id` | integer | no |  | FK → `objetivos_rehabilitacion.id` (on delete restrict) |
| `codigo` | varchar | no |  |  |
| `descripcion` | text | no |  |  |
| `apoyo` | varchar | sí |  |  |
| `actividad` | text | sí |  |  |
| `logro` | varchar | sí |  |  |
| `orden` | integer | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `único (evolucion_id, programa_objetivo_id)`

## `evoluciones`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `sesion_id` | integer | no |  | FK → `sesiones.id` (on delete restrict) |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | no |  | FK → `episodios.id` (on delete restrict) |
| `area_id` | integer | no |  | FK → `areas_intervencion.id` (on delete restrict) |
| `programa_id` | integer | no |  | FK → `programas.id` (on delete restrict) |
| `numero_sesion` | integer | sí |  |  |
| `tipo` | varchar | no | `individual` |  |
| `sin_novedad` | tinyint | no | `0` |  |
| `observaciones` | text | sí |  |  |
| `estado` | varchar | no | `borrador` |  |
| `autor_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `version` | integer | no | `1` |  |
| `firmado_at` | datetime | sí |  |  |
| `sello` | text | sí |  |  |
| `firma_hash` | varchar | sí |  |  |
| `anulada_at` | datetime | sí |  |  |
| `anulada_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `motivo_anulacion` | text | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(episodio_id, area_id, numero_sesion)`, `(paciente_id, area_id, estado)`, `(sesion_id, estado)`

## `formato_versiones`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `formato_id` | integer | no |  | FK → `formatos.id` (on delete restrict) |
| `version` | integer | no |  |  |
| `esquema` | text | no |  |  |
| `estado` | varchar | no | `borrador` |  |
| `publicada_at` | datetime | sí |  |  |
| `publicada_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `único (formato_id, version)`

## `formatos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `codigo` | varchar | no |  | único |
| `nombre` | varchar | no |  |  |
| `tipo_documento` | varchar | no |  |  |
| `servicio` | varchar | sí |  |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `hc_documentos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `historia_clinica_id` | integer | no |  | FK → `historias_clinicas.id` (on delete restrict) |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | sí |  | FK → `episodios.id` (on delete restrict) |
| `formato_version_id` | integer | no |  | FK → `formato_versiones.id` (on delete restrict) |
| `tipo` | varchar | no |  |  |
| `autor_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `estado` | varchar | no | `borrador` |  |
| `contenido` | text | no |  |  |
| `firmado_at` | datetime | sí |  |  |
| `sello` | text | sí |  |  |
| `firma_hash` | varchar | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `area_id` | integer | sí |  | FK → `areas_intervencion.id` (on delete restrict) |

Índices: `(episodio_id, tipo, area_id)`, `(paciente_id, tipo, estado)`

## `hc_notas_aclaracion`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `hc_documento_id` | integer | no |  | FK → `hc_documentos.id` (on delete restrict) |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `autor_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `texto` | text | no |  |  |
| `firmado_at` | datetime | no |  |  |
| `sello` | text | no |  |  |
| `firma_hash` | varchar | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `historias_clinicas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict); único |
| `abierta_at` | datetime | no |  |  |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `historias_clinicas_ingreso`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete cascade) |
| `medico_id` | integer | no |  | FK → `usuarios.id` |
| `motivo_consulta` | text | no |  |  |
| `enfermedad_actual` | text | no |  |  |
| `anamnesis` | text | no |  |  |
| `ant_personales` | text | sí |  |  |
| `ant_familiares` | text | sí |  |  |
| `ant_quirurgicos` | text | sí |  |  |
| `ant_patologicos` | text | sí |  |  |
| `ant_farmacologicos` | text | sí |  |  |
| `ant_ginecolologicos` | text | sí |  |  |
| `impresion_diagnostica` | text | no |  |  |
| `origen_enfermedad` | varchar | no |  |  |
| `plan_tratamiento` | text | no |  |  |
| `pronostico` | text | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `deleted_at` | datetime | sí |  |  |

## `ingreso_documentos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `ingreso_id` | integer | no |  | FK → `ingresos.id` (on delete restrict) |
| `documento_ingreso_id` | integer | no |  | FK → `documentos_ingreso.id` (on delete restrict) |
| `estado` | varchar | sí |  |  |
| `adjunto_id` | integer | sí |  | FK → `adjuntos.id` (on delete restrict) |
| `observacion` | varchar | sí |  |  |
| `updated_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `único (ingreso_id, documento_ingreso_id)`

## `ingresos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict); único |
| `fecha_ingreso` | datetime | no |  |  |
| `servicio_destino` | varchar | no |  |  |
| `motivo_consulta` | text | sí |  |  |
| `cie10_id` | integer | sí |  | FK → `cie10.id` (on delete restrict) |
| `diagnostico_orden` | varchar | sí |  |  |
| `horas_ordenadas` | integer | sí |  |  |
| `fecha_orden_medica` | date | sí |  |  |
| `ips_ordenadora` | varchar | sí |  |  |
| `usa_ruta` | tinyint | no | `0` |  |
| `jornada` | varchar | sí |  |  |
| `dias` | text | sí |  |  |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `updated_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `modalidades_horas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `horas_mes` | integer | no |  | único |
| `nombre` | varchar | no |  |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `niveles_funcionalidad`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `nombre` | varchar | no |  | único |
| `orden` | integer | no | `0` |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `objetivos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `nombre` | varchar | no |  |  |
| `descripcion` | text | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `objetivos_rehabilitacion`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `area_id` | integer | no |  | FK → `areas_intervencion.id` (on delete restrict) |
| `codigo` | varchar | no |  |  |
| `descripcion` | text | no |  |  |
| `marca` | varchar | sí |  |  |
| `orden` | integer | no | `0` |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(area_id, activo, orden)`, `único (area_id, codigo)`

## `ordenes_medicas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete cascade) |
| `medico_id` | integer | no |  | FK → `usuarios.id` |
| `descripcion` | text | no |  |  |
| `fecha_orden` | date | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `deleted_at` | datetime | sí |  |  |

## `ordenes_programa`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_origen_id` | integer | no |  | FK → `episodios.id` (on delete restrict) |
| `hc_documento_id` | integer | no |  | FK → `hc_documentos.id` (on delete restrict) |
| `horas_ordenadas` | integer | no |  |  |
| `observaciones` | text | sí |  |  |
| `estado` | varchar | no | `pendiente` |  |
| `episodio_destino_id` | integer | sí |  | FK → `episodios.id` (on delete restrict) |
| `autor_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `atendida_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `atendida_at` | datetime | sí |  |  |
| `anulada_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `anulada_at` | datetime | sí |  |  |
| `motivo_anulacion` | text | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(estado, created_at)`, `(paciente_id)`

## `pacientes`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `tipo_documento` | varchar | no |  |  |
| `cedula` | varchar | no |  |  |
| `nombres` | varchar | no |  |  |
| `apellidos` | varchar | no |  |  |
| `fecha_nacimiento` | date | no |  |  |
| `sexo` | varchar | no |  |  |
| `direccion` | varchar | no |  |  |
| `barrio` | varchar | no |  |  |
| `telefono` | varchar | no |  |  |
| `correo` | varchar | sí |  |  |
| `ocupacion` | varchar | sí |  |  |
| `eps` | varchar | no |  |  |
| `regimen_salud` | varchar | sí |  |  |
| `categoria_eps` | varchar | sí |  |  |
| `nombre_responsable` | varchar | sí |  |  |
| `telefono_responsable` | varchar | sí |  |  |
| `parentesco_responsable` | varchar | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `deleted_at` | datetime | sí |  |  |
| `sede_id` | integer | sí |  | FK → `sedes.id` (on delete restrict) |
| `eps_id` | integer | sí |  | FK → `eps.id` (on delete restrict) |
| `documento_provisional` | tinyint | no | `0` |  |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `updated_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |

Índices: `(tipo_documento, cedula)`, `(apellidos, nombres)`, `único (tipo_documento, cedula)`

## `parametros`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `clave` | varchar | no |  | único |
| `valor` | text | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `parametros_historial`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `clave` | varchar | no |  |  |
| `valor_anterior` | text | sí |  |  |
| `valor_nuevo` | text | no |  |  |
| `usuario_id` | integer | sí |  | FK → `usuarios.id` (on delete set null) |
| `created_at` | datetime | sí |  |  |

Índices: `(clave)`

## `password_reset_codes`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `correo` | varchar | no |  |  |
| `code` | varchar | no |  |  |
| `created_at` | datetime | sí |  |  |
| `intentos` | integer | no | `0` |  |

Índices: `(correo)`

## `permiso_rol`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `rol_id` | integer | no |  | FK → `roles.id` (on delete cascade) |
| `permiso_id` | integer | no |  | FK → `permisos.id` (on delete cascade) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `único (rol_id, permiso_id)`

## `permisos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `nombre` | varchar | no |  |  |
| `vista` | varchar | no |  | único |
| `descripcion` | varchar | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `personal_access_tokens`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `tokenable_type` | varchar | no |  |  |
| `tokenable_id` | integer | no |  |  |
| `name` | text | no |  |  |
| `token` | varchar | no |  | único |
| `abilities` | text | sí |  |  |
| `last_used_at` | datetime | sí |  |  |
| `expires_at` | datetime | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(expires_at)`, `(tokenable_type, tokenable_id)`

## `plantillas_evolucion`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `area_id` | integer | sí |  | FK → `areas_intervencion.id` (on delete restrict) |
| `objetivo_id` | integer | sí |  | FK → `objetivos_rehabilitacion.id` (on delete restrict) |
| `nombre` | varchar | no |  |  |
| `texto` | text | no |  |  |
| `activo` | tinyint | no | `1` |  |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(area_id, objetivo_id, activo)`

## `portal_accesos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `usuario_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `responsable_id` | integer | sí |  | FK → `responsables.id` (on delete restrict) |
| `estado` | varchar | no | `invitado` |  |
| `invitado_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `invitado_at` | datetime | sí |  |  |
| `activado_at` | datetime | sí |  |  |
| `revocado_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `revocado_at` | datetime | sí |  |  |
| `motivo_revocacion` | text | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(paciente_id, estado)`, `(usuario_id, estado)`

## `portal_invitaciones`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `usuario_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `codigo_hash` | varchar | no |  |  |
| `expira_at` | datetime | no |  |  |
| `intentos` | integer | no | `0` |  |
| `usada_at` | datetime | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(usuario_id, usada_at)`

## `pqrs`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `radicado` | varchar | no |  | único |
| `tipo` | varchar | no |  |  |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `usuario_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `asunto` | varchar | no |  |  |
| `descripcion` | text | no |  |  |
| `estado` | varchar | no | `recibida` |  |
| `vence_el` | date | no |  |  |
| `tramitada_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `tramitada_at` | datetime | sí |  |  |
| `nota_tramite` | text | sí |  |  |
| `respuesta` | text | sí |  |  |
| `respondida_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `respondida_at` | datetime | sí |  |  |
| `cerrada_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `cerrada_at` | datetime | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(estado, vence_el)`, `(paciente_id, created_at)`, `(usuario_id)`

## `programa_objetivos`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `programa_id` | integer | no |  | FK → `programas.id` (on delete restrict) |
| `area_id` | integer | no |  | FK → `areas_intervencion.id` (on delete restrict) |
| `objetivo_id` | integer | no |  | FK → `objetivos_rehabilitacion.id` (on delete restrict) |
| `codigo` | varchar | no |  |  |
| `descripcion` | text | no |  |  |
| `orden` | integer | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(programa_id, area_id, orden)`, `único (programa_id, objetivo_id)`

## `programas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | no |  | FK → `episodios.id` (on delete restrict) |
| `version` | integer | no |  |  |
| `programa_anterior_id` | integer | sí |  | FK → `programas.id` (on delete restrict) |
| `estado` | varchar | no | `borrador` |  |
| `modalidad_id` | integer | sí |  | FK → `modalidades_horas.id` (on delete restrict) |
| `canal_id` | integer | sí |  | FK → `canales_aprendizaje.id` (on delete restrict) |
| `nivel_funcionalidad_id` | integer | sí |  | FK → `niveles_funcionalidad.id` (on delete restrict) |
| `observaciones` | text | sí |  |  |
| `autor_id` | integer | no |  | FK → `usuarios.id` (on delete restrict) |
| `resumen` | text | sí |  |  |
| `vigente_desde` | date | sí |  |  |
| `revisar_en` | date | sí |  |  |
| `firmado_at` | datetime | sí |  |  |
| `sello` | text | sí |  |  |
| `firma_hash` | varchar | sí |  |  |
| `reemplazado_at` | datetime | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `único (episodio_id, version)`, `(paciente_id, estado)`

## `responsables`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `nombre` | varchar | no |  |  |
| `parentesco` | varchar | no |  |  |
| `tipo_documento` | varchar | sí |  |  |
| `numero_documento` | varchar | sí |  |  |
| `telefono` | varchar | sí |  |  |
| `correo` | varchar | sí |  |  |
| `es_firmante` | tinyint | no | `0` |  |
| `activo` | tinyint | no | `1` |  |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `updated_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

Índices: `(paciente_id, activo)`

## `respuestas`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `actividad_id` | integer | no |  | FK → `actividades.id` (on delete cascade) |
| `texto_predeterminado` | text | sí |  |  |

## `resultados_terapias`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `terapia_id` | integer | no |  | FK → `terapias.id` (on delete cascade) |
| `respuesta_id` | integer | no |  | FK → `respuestas.id` |
| `marcado` | tinyint | no | `0` |  |
| `notas_libres` | text | sí |  |  |

## `roles`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `nombre` | varchar | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `es_sistema` | tinyint | no | `0` |  |

## `sedes`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `nombre` | varchar | no |  | único |
| `codigo` | varchar | sí |  | único |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `sesiones`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `cronograma_id` | integer | no |  | FK → `cronogramas.id` (on delete restrict) |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete restrict) |
| `episodio_id` | integer | no |  | FK → `episodios.id` (on delete restrict) |
| `sede_id` | integer | sí |  | FK → `sedes.id` (on delete restrict) |
| `fecha` | date | no |  |  |
| `hora_inicio` | time | no |  |  |
| `hora_fin` | time | no |  |  |
| `estado` | varchar | no | `programada` |  |
| `motivo` | text | sí |  |  |
| `reprogramada_de_id` | integer | sí |  | FK → `sesiones.id` (on delete restrict) |
| `created_by` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `llegada_at` | datetime | sí |  |  |
| `llegada_por` | integer | sí |  | FK → `usuarios.id` (on delete restrict) |

Índices: `(cronograma_id, estado)`, `(fecha, sede_id, estado)`, `(paciente_id, fecha)`

## `terapias`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `paciente_id` | integer | no |  | FK → `pacientes.id` (on delete cascade) |
| `profesional_id` | integer | no |  | FK → `usuarios.id` |
| `objetivo_id` | integer | no |  | FK → `objetivos.id` |
| `actividad_id` | integer | no |  | FK → `actividades.id` |
| `especialidad_id` | integer | no |  | FK → `especialidades.id` |
| `firma_electronica` | text | no |  |  |
| `fecha_hora` | datetime | no |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `deleted_at` | datetime | sí |  |  |

## `tipos_documento`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `codigo` | varchar | no |  | único |
| `nombre` | varchar | no |  | único |
| `es_provisional` | tinyint | no | `0` |  |
| `activo` | tinyint | no | `1` |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |

## `usuario_sedes`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `usuario_id` | integer | no |  | PK; FK → `usuarios.id` (on delete restrict) |
| `sede_id` | integer | no |  | PK; FK → `sedes.id` (on delete restrict) |

## `usuarios`

| Columna | Tipo | Nulo | Default | Detalles |
| :--- | :--- | :---: | :--- | :--- |
| `id` | integer | no |  | PK, autoincremental |
| `nombre` | varchar | no |  |  |
| `rol_id` | integer | no |  | FK → `roles.id` |
| `especialidad_id` | integer | sí |  | FK → `especialidades.id` |
| `correo` | varchar | no |  | único |
| `email_verified_at` | datetime | sí |  |  |
| `password` | varchar | no |  |  |
| `esta_activo` | tinyint | no | `1` |  |
| `remember_token` | varchar | sí |  |  |
| `created_at` | datetime | sí |  |  |
| `updated_at` | datetime | sí |  |  |
| `deleted_at` | datetime | sí |  |  |
| `debe_cambiar_clave` | tinyint | no | `0` |  |
| `intentos_fallidos` | integer | no | `0` |  |
| `bloqueado_hasta` | datetime | sí |  |  |
| `ultimo_acceso_at` | datetime | sí |  |  |
| `acceso_expira_at` | datetime | sí |  |  |
| `documento_identidad` | varchar | sí |  |  |
| `profesion` | varchar | sí |  |  |
