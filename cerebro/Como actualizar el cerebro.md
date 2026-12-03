# Cómo actualizar el cerebro

Regla acordada con el usuario (2026-12-02): el cerebro se actualiza **en cada etapa y en cada commit**.

**En cada commit** (en `AvanzarIPS` o `Avanzar`):
1. Agregar una fila arriba en [[Registro de commits]]: hash, repo, rama, fecha y resumen.
2. Tocar la nota de la etapa en curso (sección "Avance") y la del módulo afectado.

**Al cerrar una etapa o bloque:**
1. Completar la nota de la etapa: entregables, decisiones, pendientes y estado de aprobación.
2. Actualizar [[00 Inicio]] (estado actual), [[Decisiones clave]], [[Pendientes del cliente]] y [[Pendientes tecnicos]].

**Copia en el repositorio (desde 2026-12-03, a pedido del usuario):** el backend `AvanzarIPS` lleva una copia en `cerebro/` para que los colegas la abran en Obsidian. La bóveda de trabajo sigue en `AVANZAR\cerebro`. Antes de cada commit del backend se sincroniza:

```powershell
robocopy C:\MisProgramas\repos\AVANZAR\cerebro C:\MisProgramas\repos\AVANZAR\AvanzarIPS\cerebro /MIR /XF workspace.json
```

`.obsidian/workspace.json` es el estado de las ventanas de cada persona y no se versiona.

**Convenciones:** sin datos reales de pacientes ni credenciales. Etiquetas: `#etapa`, `#modulo`, `#pendiente`, `#decision`. Las decisiones se citan por su número en `09-decisions-log.md`.
