# Decisiones clave #decision

El registro completo está en `documentation/09-decisions-log.md`.

| # | Decisión | Etapa |
|---|---|---|
| D1/D6 | Se mantiene Laravel | [[Etapa 2 - Diseno]] |
| 31 | Token en cookie HttpOnly `avanzar_token` | [[Etapa 3 - Fundacion]] |
| 33 | Dashboard por permiso; el Superadmin no ve cifras clínicas | [[Etapa 3 - Fundacion]] |
| 36 | D9 sin confirmar: solo migraciones aditivas | [[Bloque 4a - Pacientes e HC]] |
| 39 | Alcance de pacientes por sede | [[Bloque 4a - Pacientes e HC]] |
| 42 | HC con formatos versionados y firma sellada | [[Bloque 4a - Pacientes e HC]] |
| 47 | De F2 solo se leen las 7 hojas de catálogo | [[Bloque 4b - Rehabilitacion]] |
| 48 | Alcance del profesional "a su cargo" | [[Bloque 4b - Rehabilitacion]] |
| 60 | C1–C4: zona horaria, consulta sin formato, sin porcentajes, 1 sesión = 1 hora | [[Bloque 4c - Consulta externa y reportes]] |
| 68 | Bloque 4c aprobado | [[Bloque 4c - Consulta externa y reportes]] |
| 69 | Etapa 5 autorizada con E1–E4 | [[Etapa 5 - Portal externo]] |
| 70 | Rol `Portal` sin sedes; invitación con código; revocación con motivo | [[M11 Portal externo]] |
| 72 | PQRS con radicado, días hábiles (A VALIDAR) y flujo | [[M11 Portal externo]] |
| 73 | Etapa 5 terminada | [[Etapa 5 - Portal externo]] |
| 74 | Etapa 5 aprobada; Etapa 6 solo si se pide | [[Etapa 5 - Portal externo]] |
| 75 | Etapa 6 autorizada con P1–P4 | [[Etapa 6 - Pruebas]] |
| 76 | MySQL: índice con nombre explícito y hash de firma canónico (`HashFirma`) | [[Etapa 6 - Pruebas]], [[M5 Historia clinica y consentimientos]] |
| 77 | Vitest 4.1.12 (3.x tenía vulnerabilidades) | [[Etapa 6 - Pruebas]] |
| 78 | Lint en cero sin cambiar la lógica; `ForgotPassword` queda como hallazgo | [[Etapa 6 - Pruebas]] |
| 79 | Matriz de pruebas y dos pruebas nuevas del portal | [[Etapa 6 - Pruebas]], [[M11 Portal externo]] |
| 80 | Accesibilidad básica: `lang`, título, nombres accesibles, un `h1` | [[Etapa 6 - Pruebas]] |
| 81 | Carga indicativa: medir, no optimizar (C1–C4) | [[Etapa 6 - Pruebas]] |
| 82 | Etapa 6 aprobada; A35 corregido; etapa siguiente no autorizada | [[Etapa 6 - Pruebas]] |
| 83 | Revisión en celular y tablet con ajustes de diseño; sin avanzar de etapa | [[Etapa 6 - Pruebas]] |
| 87 | Cerebro versionado en el backend y `GUIA-LOCAL.md` para colegas, con datos ficticios por script | [[Etapa 6 - Pruebas]] |
| 86 | Validación del backend en español (`lang/es`); se activa con `APP_LOCALE=es` | [[Etapa 6 - Pruebas]] |
| 85 | Selects, tablas, listas, diálogos y validaciones por campo en MUI; login solo con el logo; A42 (validación del backend en inglés) | [[Etapa 6 - Pruebas]] |
| 84 | Rediseño con MUI y la marca: radio de 4 px, loaders con icono, menú del usuario con Perfil, tooltips | [[Etapa 6 - Pruebas]], [[Arquitectura]] |
