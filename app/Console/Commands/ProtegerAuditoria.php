<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Activa (o quita) triggers que impiden modificar registros inmutables a nivel de base de datos:
 * - `auditoria_cambios`: sin UPDATE ni DELETE.
 * - `hc_documentos`: sin UPDATE de documentos firmados y sin DELETE (HC-03).
 * - `hc_notas_aclaracion` y `escalas_aplicadas`: sin UPDATE ni DELETE.
 * - `programas` y `programa_objetivos`: lo firmado no cambia (salvo vigente -> reemplazado) y nada se borra.
 * - `evoluciones` y `evolucion_objetivos`: lo firmado no cambia (salvo firmada -> anulada) y nada se borra.
 * Complementa el bloqueo de Eloquent: tambien frena SQL directo. Es una accion deliberada del operador
 * (en MySQL requiere privilegio TRIGGER y, con binlog activo, puede requerir log_bin_trust_function_creators).
 * Recomendado ademas: revocar UPDATE/DELETE sobre esas tablas al usuario de BD de la aplicacion.
 */
class ProtegerAuditoria extends Command
{
    protected $signature = 'auditoria:proteger {--quitar : Elimina los triggers de proteccion}';

    protected $description = 'Impide modificar la auditoria y la HC firmada a nivel de base de datos';

    /** nombre => [operacion, tabla, condicion sobre OLD (null = siempre), mensaje] */
    private const TRIGGERS = [
        'auditoria_cambios_no_update' => ['UPDATE', 'auditoria_cambios', null, 'Auditoria inmodificable'],
        'auditoria_cambios_no_delete' => ['DELETE', 'auditoria_cambios', null, 'Auditoria inmodificable'],
        'hc_documentos_firmado_no_update' => ['UPDATE', 'hc_documentos', "OLD.estado = 'firmado'", 'Documento de HC firmado inmodificable'],
        'hc_documentos_no_delete' => ['DELETE', 'hc_documentos', null, 'Documento de HC no eliminable'],
        'hc_notas_aclaracion_no_update' => ['UPDATE', 'hc_notas_aclaracion', null, 'Nota de aclaracion inmodificable'],
        'hc_notas_aclaracion_no_delete' => ['DELETE', 'hc_notas_aclaracion', null, 'Nota de aclaracion inmodificable'],
        'escalas_aplicadas_no_update' => ['UPDATE', 'escalas_aplicadas', null, 'Escala firmada inmodificable'],
        'escalas_aplicadas_no_delete' => ['DELETE', 'escalas_aplicadas', null, 'Escala firmada inmodificable'],
        // Programas (4b.3): un vigente solo puede pasar a reemplazado; un reemplazado no cambia; nada se borra.
        'programas_firmado_no_update' => ['UPDATE', 'programas', "OLD.estado = 'reemplazado' OR (OLD.estado = 'vigente' AND NEW.estado <> 'reemplazado')", 'Programa firmado inmodificable'],
        'programas_no_delete' => ['DELETE', 'programas', null, 'Programa no eliminable'],
        'programa_objetivos_firmado_no_update' => ['UPDATE', 'programa_objetivos', "(SELECT estado FROM programas WHERE id = OLD.programa_id) <> 'borrador'", 'Objetivos de programa firmado inmodificables'],
        'programa_objetivos_firmado_no_delete' => ['DELETE', 'programa_objetivos', "(SELECT estado FROM programas WHERE id = OLD.programa_id) <> 'borrador'", 'Objetivos de programa firmado inmodificables'],
        // Evoluciones (4b.6): una firmada solo pasa a anulada; una anulada no cambia; nada se borra.
        'evoluciones_firmada_no_update' => ['UPDATE', 'evoluciones', "OLD.estado = 'anulada' OR (OLD.estado = 'firmada' AND NEW.estado <> 'anulada')", 'Evolucion firmada inmodificable'],
        'evoluciones_no_delete' => ['DELETE', 'evoluciones', null, 'Evolucion no eliminable'],
        'evolucion_objetivos_firmada_no_update' => ['UPDATE', 'evolucion_objetivos', "(SELECT estado FROM evoluciones WHERE id = OLD.evolucion_id) <> 'borrador'", 'Objetivos de evolucion firmada inmodificables'],
        'evolucion_objetivos_firmada_no_delete' => ['DELETE', 'evolucion_objetivos', "(SELECT estado FROM evoluciones WHERE id = OLD.evolucion_id) <> 'borrador'", 'Objetivos de evolucion firmada inmodificables'],
    ];

    public function handle(): int
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            $this->error("Driver no soportado: {$driver}.");

            return self::FAILURE;
        }

        foreach (self::TRIGGERS as $nombre => [$operacion, $tabla, $condicion, $mensaje]) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$nombre}");

            if ($this->option('quitar')) {
                continue;
            }

            if ($driver === 'sqlite') {
                $when = $condicion ? " WHEN {$condicion}" : '';
                DB::unprepared("CREATE TRIGGER {$nombre} BEFORE {$operacion} ON {$tabla}{$when} BEGIN SELECT RAISE(ABORT, '{$mensaje}'); END");
            } else {
                $senal = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensaje}'";
                DB::unprepared($condicion
                    ? "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON {$tabla} FOR EACH ROW BEGIN IF {$condicion} THEN {$senal}; END IF; END"
                    : "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON {$tabla} FOR EACH ROW {$senal}");
            }
        }

        $this->info($this->option('quitar')
            ? 'Protección retirada.'
            : 'Protección activa: auditoría, documentos de HC firmados, notas de aclaración, escalas, programas y evoluciones firmados bloqueados en la base de datos.');

        return self::SUCCESS;
    }
}
