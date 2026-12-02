<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AccionAuditoria;
use App\Models\AreaIntervencion;
use App\Models\CanalAprendizaje;
use App\Models\NivelFuncionalidad;
use App\Models\ObjetivoRehabilitacion;
use App\Support\Auditoria;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Importa el catalogo de objetivos de rehabilitacion desde el formato F2 (decision 47).
 *
 * Lee SOLO las hojas de catalogo: CANAL, FUNCIONALIDAD y una hoja por area (su nombre = codigo del area).
 * Las hojas de captura e impresion (DILIGENCIAR, IMPRIMIR) no se cargan nunca: pueden tener datos de pacientes.
 * Hojas de area: columna A = codigo, B = marca (opcional), C = texto del objetivo; fila 1 = encabezado.
 * Hoja CANAL: A = nombre, C = descripcion. Hoja FUNCIONALIDAD: A = nombre.
 *
 * Inserta o actualiza por (area, codigo); no borra ni desactiva lo que falte en el archivo.
 * Todo o nada: con un error no se guarda nada. Un codigo repetido en la misma hoja es error, salvo con
 * --omitir-repetidos, que carga la primera aparicion (lo mismo que devuelve hoy el VLOOKUP de F2) y lista las omitidas.
 */
class ImportarObjetivos extends Command
{
    protected $signature = 'catalogos:importar-objetivos {archivo : Ruta del Excel con la estructura de F2}
        {--simular : Valida sin guardar}
        {--omitir-repetidos : Carga la primera aparicion de un codigo repetido y omite las demas}';

    protected $description = 'Importa o actualiza areas, objetivos, canales y funcionalidad desde las hojas de catalogo de F2';

    private const HOJAS_FIJAS = ['CANAL', 'FUNCIONALIDAD'];

    private const MAX_FILAS = 5000;

    public function handle(): int
    {
        $ruta = (string) $this->argument('archivo');
        if (! is_file($ruta) || ! is_readable($ruta)) {
            $this->error("No se puede leer el archivo: {$ruta}");

            return self::FAILURE;
        }

        $areas = AreaIntervencion::where('activo', true)->pluck('id', 'codigo')->all();
        if ($areas === []) {
            $this->error('No hay areas de intervencion activas. Ejecuta antes CatalogosRehabilitacionSeeder.');

            return self::FAILURE;
        }

        try {
            $lector = IOFactory::createReaderForFile($ruta);
            $presentes = $lector->listWorksheetNames($ruta);
        } catch (Throwable) {
            $this->error('El archivo no es un libro de Excel valido.');

            return self::FAILURE;
        }

        $faltan = array_diff(array_merge(self::HOJAS_FIJAS, array_keys($areas)), $presentes);
        if ($faltan !== []) {
            $this->error('Faltan hojas de catalogo: '.implode(', ', $faltan));

            return self::FAILURE;
        }

        // Solo las hojas de catalogo, solo columnas A-C y un numero acotado de filas (F2 declara ~12 400 filas vacias).
        $lector->setReadDataOnly(true);
        $lector->setLoadSheetsOnly(array_merge(self::HOJAS_FIJAS, array_keys($areas)));
        $lector->setReadFilter(new class(self::MAX_FILAS) implements IReadFilter
        {
            public function __construct(private readonly int $max) {}

            public function readCell($columnAddress, $row, $worksheetName = ''): bool
            {
                return (int) $row <= $this->max && in_array($columnAddress, ['A', 'B', 'C'], true);
            }
        });
        $libro = $lector->load($ruta);

        $errores = [];
        $omitidas = [];
        $objetivos = [];

        foreach ($areas as $codigoArea => $areaId) {
            $objetivos[$codigoArea] = $this->leerArea($libro->getSheetByName($codigoArea), $codigoArea, (int) $areaId, $errores, $omitidas);
        }
        $canales = $this->leerCanales($libro->getSheetByName('CANAL'), $errores);
        $niveles = $this->leerNiveles($libro->getSheetByName('FUNCIONALIDAD'), $errores);
        $libro->disconnectWorksheets();

        foreach (array_slice($errores, 0, 50) as $e) {
            $this->warn($e);
        }
        if (count($errores) > 50) {
            $this->warn('... y '.(count($errores) - 50).' errores mas.');
        }
        foreach ($omitidas as $o) {
            $this->line("Omitida: {$o}");
        }

        $resumen = [];
        foreach ($objetivos as $codigoArea => $filas) {
            $existentes = ObjetivoRehabilitacion::where('area_id', $areas[$codigoArea])->whereIn('codigo', array_column($filas, 'codigo'))->count();
            $resumen[$codigoArea] = ['filas' => count($filas), 'nuevas' => count($filas) - $existentes];
            $this->info(sprintf('%s: %d objetivos (nuevos: %d, actualizados: %d)', $codigoArea, count($filas), count($filas) - $existentes, $existentes));
        }
        $this->info(sprintf('Canales: %d. Funcionalidad: %d. Con error: %d. Omitidas por repetidas: %d.', count($canales), count($niveles), count($errores), count($omitidas)));

        if ($this->option('simular')) {
            $this->info('Simulacion: no se guardo nada.');

            return $errores ? self::FAILURE : self::SUCCESS;
        }

        if ($errores) {
            $this->error('No se importo nada: corrige los errores y vuelve a ejecutar (la carga es todo o nada).');

            return self::FAILURE;
        }

        DB::transaction(function () use ($objetivos, $canales, $niveles): void {
            $ahora = now();
            foreach ($objetivos as $filas) {
                foreach (array_chunk($filas, 300) as $lote) {
                    ObjetivoRehabilitacion::upsert(
                        array_map(fn ($f) => $f + ['activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora], $lote),
                        ['area_id', 'codigo'],
                        ['descripcion', 'marca', 'orden', 'updated_at'],
                    );
                }
            }
            CanalAprendizaje::upsert(
                array_map(fn ($c) => $c + ['activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora], $canales),
                ['nombre'],
                ['descripcion', 'orden', 'updated_at'],
            );
            foreach ($niveles as $i => $nombre) {
                NivelFuncionalidad::firstOrCreate(['nombre' => $nombre], ['orden' => ($i + 1) * 10, 'activo' => true]);
            }
        });

        Auditoria::registrar(AccionAuditoria::CARGA_MASIVA, 'objetivos_rehabilitacion', 0, [
            'areas' => $resumen,
            'canales' => count($canales),
            'funcionalidad' => count($niveles),
            'omitidas' => count($omitidas),
        ]);

        $this->info('Catalogo de objetivos actualizado.');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $errores
     * @param  list<string>  $omitidas
     * @return list<array{area_id: int, codigo: string, descripcion: string, marca: ?string, orden: int}>
     */
    private function leerArea(Worksheet $hoja, string $codigoArea, int $areaId, array &$errores, array &$omitidas): array
    {
        if (! str_contains(mb_strtoupper($this->celda($hoja, 'A', 1)), 'CODIGO')) {
            $errores[] = "{$codigoArea}: la fila 1 debe ser el encabezado (CODIGO en la columna A)";

            return [];
        }

        $filas = [];
        $vistos = [];
        for ($r = 2, $ultima = $this->ultimaFila($hoja); $r <= $ultima; $r++) {
            $codigo = $this->celda($hoja, 'A', $r);
            $marca = $this->celda($hoja, 'B', $r);
            $texto = $this->celda($hoja, 'C', $r);

            // Filas vacias o de relleno (F2 cierra cada hoja con una fila "." / ".").
            if (in_array($codigo, ['', '.'], true) && in_array($texto, ['', '.'], true)) {
                continue;
            }

            $problema = match (true) {
                ! preg_match('/^\d+(\.\d+){0,5}$/', $codigo) => "codigo invalido '".mb_substr($codigo, 0, 20)."'",
                $texto === '' => 'objetivo sin texto',
                mb_strlen($texto) > 2000 => 'texto mayor a 2000 caracteres',
                mb_strlen($marca) > 5 => 'marca mayor a 5 caracteres',
                default => null,
            };
            if ($problema) {
                $errores[] = "{$codigoArea} fila {$r}: {$problema}";
                continue;
            }

            if (isset($vistos[$codigo])) {
                $mensaje = "{$codigoArea} fila {$r}: codigo {$codigo} repetido (primera aparicion en la fila {$vistos[$codigo]})";
                if ($this->option('omitir-repetidos')) {
                    $omitidas[] = $mensaje;
                } else {
                    $errores[] = $mensaje;
                }
                continue;
            }

            $vistos[$codigo] = $r;
            $filas[] = [
                'area_id' => $areaId,
                'codigo' => $codigo,
                'descripcion' => $texto,
                'marca' => $marca === '' ? null : $marca,
                'orden' => count($filas) * 10 + 10,
            ];
        }

        if ($filas === []) {
            $errores[] = "{$codigoArea}: la hoja no tiene objetivos";
        }

        return $filas;
    }

    /**
     * @param  list<string>  $errores
     * @return list<array{nombre: string, descripcion: ?string, orden: int}>
     */
    private function leerCanales(Worksheet $hoja, array &$errores): array
    {
        $canales = [];
        for ($r = 1, $ultima = $this->ultimaFila($hoja); $r <= $ultima; $r++) {
            $nombre = $this->celda($hoja, 'A', $r);
            if ($nombre === '') {
                continue; // incluye las filas con solo una marca en la columna B
            }
            if (mb_strlen($nombre) > 255 || isset($canales[$nombre])) {
                $errores[] = "CANAL fila {$r}: nombre repetido o mayor a 255 caracteres";
                continue;
            }
            $descripcion = $this->celda($hoja, 'C', $r);
            $canales[$nombre] = ['nombre' => $nombre, 'descripcion' => $descripcion === '' ? null : $descripcion, 'orden' => (count($canales) + 1) * 10];
        }
        if ($canales === []) {
            $errores[] = 'CANAL: la hoja no tiene canales';
        }

        return array_values($canales);
    }

    /**
     * @param  list<string>  $errores
     * @return list<string>
     */
    private function leerNiveles(Worksheet $hoja, array &$errores): array
    {
        $niveles = [];
        for ($r = 1, $ultima = $this->ultimaFila($hoja); $r <= $ultima; $r++) {
            $nombre = $this->celda($hoja, 'A', $r);
            if ($nombre !== '' && ! in_array($nombre, $niveles, true)) {
                $niveles[] = mb_substr($nombre, 0, 255);
            }
        }
        if ($niveles === []) {
            $errores[] = 'FUNCIONALIDAD: la hoja no tiene niveles';
        }

        return $niveles;
    }

    private function ultimaFila(Worksheet $hoja): int
    {
        return min(self::MAX_FILAS, $hoja->getHighestDataRow());
    }

    /** Valor de texto de una celda, sin espacios extremos (F2 tiene textos con espacio inicial). */
    private function celda(Worksheet $hoja, string $columna, int $fila): string
    {
        $coordenada = "{$columna}{$fila}";
        if (! $hoja->cellExists($coordenada)) {
            return '';
        }
        $valor = $hoja->getCell($coordenada)->getValue();

        return trim(preg_replace('/\s+/u', ' ', (string) $valor) ?? '');
    }
}
