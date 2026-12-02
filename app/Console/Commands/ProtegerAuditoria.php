<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Activa (o quita) triggers que impiden UPDATE y DELETE sobre `auditoria_cambios` a nivel de base de datos.
 * Complementa el bloqueo de Eloquent: tambien frena SQL directo. Es una accion deliberada del operador
 * (en MySQL requiere privilegio TRIGGER y, con binlog activo, puede requerir log_bin_trust_function_creators).
 * Recomendado ademas: revocar UPDATE/DELETE sobre la tabla al usuario de BD de la aplicacion.
 */
class ProtegerAuditoria extends Command
{
    protected $signature = 'auditoria:proteger {--quitar : Elimina los triggers de proteccion}';

    protected $description = 'Impide UPDATE/DELETE sobre auditoria_cambios a nivel de base de datos';

    private const TRIGGERS = ['auditoria_cambios_no_update' => 'UPDATE', 'auditoria_cambios_no_delete' => 'DELETE'];

    public function handle(): int
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            $this->error("Driver no soportado: {$driver}.");

            return self::FAILURE;
        }

        foreach (self::TRIGGERS as $nombre => $operacion) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$nombre}");

            if ($this->option('quitar')) {
                continue;
            }

            DB::unprepared($driver === 'sqlite'
                ? "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON auditoria_cambios BEGIN SELECT RAISE(ABORT, 'Auditoria inmodificable'); END"
                : "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON auditoria_cambios FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Auditoria inmodificable'");
        }

        $this->info($this->option('quitar') ? 'Protección de auditoría retirada.' : 'Auditoría protegida: UPDATE y DELETE bloqueados en la base de datos.');

        return self::SUCCESS;
    }
}
