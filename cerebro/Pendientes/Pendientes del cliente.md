# Pendientes del cliente #pendiente

La lista completa está en `documentation/10-pendientes-validacion.md`.

## Bloquean la operación
| # | Qué falta | Afecta a |
|---|---|---|
| N1 | Formato de la consulta de especialista | [[M9 Consulta externa]] |
| A1 | Archivo oficial del CIE-10 | [[M5 Historia clinica y consentimientos]] |
| A2 / N10 | Textos vigentes de los consentimientos | [[M5 Historia clinica y consentimientos]] |
| A9 | 11 códigos repetidos en F2 CONDUCTUAL | [[M6 Rehabilitacion]] |
| N2 | Archivo por EPS (¿RIPS?) | [[M10 Facturacion y reportes]] |
| N3 | Regla del CUPS | [[M10 Facturacion y reportes]] |
| N4 | Fórmula de cumplimiento y rangos 100/80/50 % | [[M10 Facturacion y reportes]], [[M3 Dashboard]] |
| N5, N6 | Horas por modalidad y regla de repetición | [[M7 Agenda y asignacion]], [[M8 Evolucion]] |
| N8, A7 | Retención de la HC y validez de las firmas (jurídico) | Todo, incluido [[M11 Portal externo]] |

## Sin bloqueo (hoy con valor provisional)
- **4a:** A3–A6.
- **4b:** A10–A17 y A19.
- **4c:** A20–A25.
- **Etapa 5:** A26–A33. Para usar el portal con personas reales bloquean A26 (quién responde PQRS), A28 (plazo legal), A31 (aviso Ley 1581 y texto del correo) y A32 (proveedor de correo). Ver [[M11 Portal externo]].
- **Etapa 6:** A34–A38. Antes de producción bloquea A38: probar con los equipos y usuarios reales (tablet para la firma, tiempo de registro de la evolución, navegadores). A37 (lock del frontend) bloquea el despliegue.
- **Proyecto:** D7 (portal empresarial), N22 (WhatsApp), N24 (rol paciente).
