# M5 — Historia clínica y consentimientos #modulo

Requisitos HC-01…07. Bloque: [[Bloque 4a - Pacientes e HC]].

- **HC:** una por paciente. Los documentos usan formatos con versiones y esquema JSON.
- **Firma:** sello y SHA-256. Lo firmado es inmutable; las correcciones se hacen con aclaraciones.
- **Formatos:** `HC_INGRESO`, `VALORACION_AREA` (4b) y `CONSULTA_EXTERNA` (4c, sin versión hasta N1).
- **Consentimientos:** plantillas versionadas **sin texto** hasta N10/A2. Firma en tablet y PDF con hash.
  - El portal muestra al firmante sus propios PDF ([[M11 Portal externo]], E2).
- **WeeFIM** calculada en el servidor.

**Pendiente:** A1 (CIE-10), A2 (textos de consentimiento), A3–A5 y A7 (validez jurídica de la firma).
