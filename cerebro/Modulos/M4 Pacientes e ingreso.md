# M4 — Pacientes e ingreso #modulo

Requisitos PAC-01…08. Bloque: [[Bloque 4a - Pacientes e HC]].

- El paciente se identifica por tipo y número de documento (N9). Hay un número provisional para menores sin documento.
- Responsables: hasta 2 activos y 1 firmante (PAC-08). En la [[Etapa 5 - Portal externo]] pueden recibir acceso al portal.
- Ingreso administrativo F1 con checklist y adjuntos. Los episodios son por servicio, con origen (PAC-05).
- Alcance por sede (decisión 39).

**Código:** `PacienteService`, `IngresoService`, `AlcancePacientes`. Frontend: `features/pacientes`.
