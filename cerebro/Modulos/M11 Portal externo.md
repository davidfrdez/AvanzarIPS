# M11 — Portal externo #modulo

Requisitos EXT-01 y EXT-02. Etapa: [[Etapa 5 - Portal externo]] (construido y aprobado el 2026-12-03).

- **Acceso (E1):** Admisión (`portal.gestionar`) invita desde la pestaña "Portal" de la ficha a un responsable activo, o al paciente adulto, que tenga correo. Código de 8 caracteres (solo su hash), vigencia `portal.invitacion_horas` (72, A VALIDAR) e intentos limitados. La persona fija su clave en `/portal/activar`.
- **Cuenta:** fila de `usuarios` con rol `Portal` (solo `portal.usar`) y sin sedes, así que los alcances internos no le devuelven nada. No se asigna desde Usuarios. Un correo de usuario interno no se reutiliza.
- **Qué ve (E2):** sus pacientes (documento enmascarado), las próximas sesiones y citas **sin motivo**, y los consentimientos que firmó, con PDF. Cada lectura se audita.
- **Corte del acceso:** revocar con motivo (el último acceso desactiva la cuenta y cierra sesiones) o desactivar al responsable en la ficha.
- **PQRS (E3):** radicado `PQRS-AAAA-NNNNNN`, cinco tipos, vence a los `pqrs.dias_habiles_respuesta` días hábiles (15, A VALIDAR jurídicamente, sin festivos A13). Flujo recibida → en trámite (nota interna) → respondida → cerrada en `/app/pqrs` (`pqrs.gestionar`, Coordinador propuesto). La respuesta no se edita.
- **No incluye:** WhatsApp (E4, N22), portal empresarial (D7) ni la HC (validación jurídica N8).

**Pendiente:** A26–A33 ([[Pendientes del cliente]]), en especial el aviso de tratamiento de datos (Ley 1581), el proveedor de correo y quién responde las PQRS. Ver [[Roles y permisos]].
