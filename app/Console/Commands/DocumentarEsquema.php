<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Regenera `database_schema.md` a partir del esquema real de la conexion actual (tras migrar).
 * Solo lee la estructura: no consulta ni exporta datos. Uso recomendado: sobre una BD SQLite recien migrada.
 */
class DocumentarEsquema extends Command
{
    protected $signature = 'docs:esquema {--salida=database_schema.md : Archivo de salida, relativo a la raiz del proyecto}';

    protected $description = 'Genera la documentacion del esquema de BD desde las migraciones aplicadas';

    private const INTERNAS = [
        'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'password_reset_tokens',
    ];

    public function handle(): int
    {
        $tablas = collect(Schema::getTables())
            ->pluck('name')
            ->reject(fn (string $t) => in_array($t, self::INTERNAS, true) || str_starts_with($t, 'sqlite_'))
            ->sort()
            ->values();

        $driver = Schema::getConnection()->getDriverName();
        $md = [
            '# Esquema de base de datos — AvanzarIPS',
            '',
            '> Generado automáticamente con `php artisan docs:esquema` el '.now()->toDateString().", sobre {$driver}, desde las migraciones (`database/migrations`).",
            '> Los tipos son los del motor usado; en MySQL 8 pueden variar (p. ej. `varchar` → `varchar(255)`, `integer` → `bigint unsigned`).',
            '> No editar a mano: regenerar tras cada migración. Se omiten tablas internas de Laravel ('.implode(', ', self::INTERNAS).').',
            '',
            'Tablas: '.$tablas->count(),
        ];

        foreach ($tablas as $tabla) {
            $fks = collect(Schema::getForeignKeys($tabla));
            $indices = collect(Schema::getIndexes($tabla));
            $pk = $indices->firstWhere('primary', true)['columns'] ?? [];
            $unicos = $indices->filter(fn ($i) => $i['unique'] && ! $i['primary']);

            $md[] = '';
            $md[] = "## `{$tabla}`";
            $md[] = '';
            $md[] = '| Columna | Tipo | Nulo | Default | Detalles |';
            $md[] = '| :--- | :--- | :---: | :--- | :--- |';

            foreach (Schema::getColumns($tabla) as $c) {
                $detalles = [];
                if (in_array($c['name'], $pk, true)) {
                    $detalles[] = 'PK'.($c['auto_increment'] ? ', autoincremental' : '');
                }
                foreach ($fks->filter(fn ($f) => $f['columns'] === [$c['name']]) as $f) {
                    $accion = $f['on_delete'] && strtolower((string) $f['on_delete']) !== 'no action' ? ' (on delete '.strtolower((string) $f['on_delete']).')' : '';
                    $detalles[] = "FK → `{$f['foreign_table']}.".implode(',', $f['foreign_columns'])."`{$accion}";
                }
                if ($unicos->contains(fn ($i) => $i['columns'] === [$c['name']])) {
                    $detalles[] = 'único';
                }
                $default = $c['default'] === null ? '' : '`'.trim((string) $c['default'], "'\"").'`';
                $md[] = sprintf('| `%s` | %s | %s | %s | %s |', $c['name'], $c['type_name'], $c['nullable'] ? 'sí' : 'no', $default, implode('; ', $detalles));
            }

            $compuestos = $indices
                ->reject(fn ($i) => $i['primary'] || ($i['unique'] && count($i['columns']) === 1))
                ->map(fn ($i) => ($i['unique'] ? 'único ' : '').'('.implode(', ', $i['columns']).')');
            if ($compuestos->isNotEmpty()) {
                $md[] = '';
                $md[] = 'Índices: '.$compuestos->map(fn ($i) => "`{$i}`")->implode(', ');
            }
        }

        $ruta = base_path((string) $this->option('salida'));
        file_put_contents($ruta, implode("\n", $md)."\n");
        $this->info("Esquema documentado en {$ruta} ({$tablas->count()} tablas).");

        return self::SUCCESS;
    }
}
