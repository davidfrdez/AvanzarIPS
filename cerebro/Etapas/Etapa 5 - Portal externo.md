---
tipo: etapa
estado: aprobada
aprobada: 2026-12-03
autorizada: 2026-12-02
ramas: etapa5-portal
commits: c0fd4dc (AvanzarIPS), 465a777 (Avanzar)
---
# Etapa 5 — Portal externo #etapa

Plan: `documentation/15-plan-etapa5.md`. Autorizada por el usuario ("Realiza toda la etapa 5"). Decisiones 69–73.

## Decisiones del usuario
- **E1:** Admisión invita al responsable (o al paciente adulto). Se activa con un código enviado al correo y no hay autorregistro.
- **E2:** el portal solo muestra los consentimientos que esa persona firmó. Nada de la HC.
- **E3:** PQRS con radicado y flujo: recibida → en trámite → respondida → cerrada.
- **E4:** WhatsApp no se construye (N22).
- Fuera de alcance: el portal empresarial (D7).

## Pasos
| Paso | Contenido | Estado |
|---|---|---|
| 5.1 | Rol `Portal`, accesos, invitación y activación (decisión 70) | hecho |
| 5.2 | Citas y consentimientos del portal (decisión 71) | hecho |
| 5.3 | PQRS con flujo y bandeja interna (decisión 72) | hecho |
| 5.4 | Frontend del portal, pestaña "Portal" y bandeja de PQRS | hecho |
| 5.5 | Documentación y cierre (decisión 73) | hecho |

## Lo construido
- **Tablas:** `portal_accesos`, `portal_invitaciones` y `pqrs` (aditivas; nada se borra). Esquema: 65 tablas.
- **Backend:** `PortalService` (invitar, reenviar, activar, revocar), `PqrsService` (radicado, días hábiles, flujo), `PortalController`, `PortalAccesoController`, `PqrsController`, correo `InvitacionPortal`. Bloque `pqrs` en el dashboard.
- **Frontend:** `/portal/activar`, `/portal`, pestaña "Portal" de la ficha y `/app/pqrs`. `ProtectedRoute` separa usuarios del portal e internos.
- **Pruebas:** `PortalTest` (10); suite completa 195. `tsc` y build correctos.
- **Prueba en el navegador** (BD temporal, datos ficticios, `MAIL_MAILER=array`): invitación → código errado rechazado → activación → portal → PQRS en trámite → respondida → cerrada.

## Hallazgos
- La primera invitación de la prueba se colgó porque el backend temporal tomó el correo del `.env`. Se repitió con `MAIL_MAILER=array`. La transacción se revirtió sin dejar datos a medias.
- El Coordinador base tiene `pacientes.todas_sedes`: en la bandeja ve las PQRS de todas las sedes (A26).

## Pendientes nuevos
A26–A33 en [[Pendientes del cliente]]: quién responde PQRS, vigencia del código, plazo legal, qué ve cada persona, mayoría de edad, aviso Ley 1581, proveedor de correo y catálogos visibles para el portal.

## Avance
- 2026-12-02: plan escrito, ramas creadas y cerebro de Obsidian iniciado.
- 2026-12-02: pasos 5.1–5.5 terminados; commits `c0fd4dc` y `465a777`.
- 2026-12-03: **aprobada por el usuario** (decisión 74). La Etapa 6 no está autorizada.

Módulo: [[M11 Portal externo]] · Anterior: [[Bloque 4c - Consulta externa y reportes]] · Siguiente: [[Etapa 6 - Pruebas]]
