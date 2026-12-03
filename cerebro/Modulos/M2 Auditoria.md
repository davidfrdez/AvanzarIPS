# M2 — Auditoría #modulo

Requisito ADM-06. Etapa: [[Etapa 3 - Fundacion]]; se amplía en cada bloque.

- `Auditoria::registrar`: cambios, lecturas clínicas, firmas, intentos fallidos y exportaciones (`EXPORTAR`, 4c). No guarda datos personales.
- Middleware `audita:` en las rutas de lectura.
- `php artisan auditoria:proteger` crea triggers que impiden editar o borrar lo firmado y la propia auditoría.

**Pendiente:** los triggers no están validados en MySQL (D16).
