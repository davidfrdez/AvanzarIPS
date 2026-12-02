<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AccionAuditoria;
use App\Models\Cie10;
use App\Support\Auditoria;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Importa el catalogo CIE-10 desde un CSV oficial entregado por el cliente (no se descarga de terceros).
 *
 * Columnas (con encabezado): codigo, descripcion, sexo_aplica (M/F/vacio), edad_minima, edad_maxima (anios, opcionales).
 * Inserta o actualiza por `codigo`; no borra ni desactiva codigos ausentes del archivo.
 * Con --simular valida todo el archivo sin escribir.
 */
class ImportarCie10 extends Command
{
    protected $signature = 'catalogos:importar-cie10 {archivo : Ruta del CSV}
        {--separador=; : Separador de columnas}
        {--simular : Valida sin guardar}';

    protected $description = 'Importa o actualiza el catalogo CIE-10 desde un archivo CSV';

    public function handle(): int
    {
        $ruta = (string) $this->argument('archivo');
        if (! is_file($ruta) || ! is_readable($ruta)) {
            $this->error("No se puede leer el archivo: {$ruta}");

            return self::FAILURE;
        }

        $sep = (string) $this->option('separador');
        $fh = fopen($ruta, 'rb');
        $encabezado = fgetcsv($fh, 0, $sep);
        if ($encabezado === false) {
            $this->error('Archivo vacio.');

            return self::FAILURE;
        }
        $encabezado = array_map(fn ($c) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $c))), $encabezado);

        foreach (['codigo', 'descripcion'] as $obligatoria) {
            if (! in_array($obligatoria, $encabezado, true)) {
                $this->error("Falta la columna obligatoria '{$obligatoria}'. Columnas esperadas: codigo;descripcion;sexo_aplica;edad_minima;edad_maxima");

                return self::FAILURE;
            }
        }

        $filas = [];
        $errores = [];
        $linea = 1;
        $vistos = [];

        while (($datos = fgetcsv($fh, 0, $sep)) !== false) {
            $linea++;
            if ($datos === [null] || count(array_filter($datos, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $f = array_combine($encabezado, array_pad(array_slice($datos, 0, count($encabezado)), count($encabezado), null));

            $codigo = strtoupper(trim((string) $f['codigo']));
            $descripcion = trim((string) $f['descripcion']);
            $sexo = strtoupper(trim((string) ($f['sexo_aplica'] ?? '')));
            $min = trim((string) ($f['edad_minima'] ?? ''));
            $max = trim((string) ($f['edad_maxima'] ?? ''));

            $problema = match (true) {
                ! preg_match('/^[A-Z][0-9A-Z.]{1,9}$/', $codigo) => 'codigo invalido',
                $descripcion === '' || mb_strlen($descripcion) > 500 => 'descripcion vacia o mayor a 500 caracteres',
                ! in_array($sexo, ['', 'M', 'F', 'A'], true) => 'sexo_aplica debe ser M, F, A o vacio',
                ($min !== '' && ! ctype_digit($min)) || ($max !== '' && ! ctype_digit($max)) => 'edades deben ser enteros',
                $min !== '' && $max !== '' && (int) $min > (int) $max => 'edad_minima mayor que edad_maxima',
                isset($vistos[$codigo]) => "codigo repetido (linea {$vistos[$codigo]})",
                default => null,
            };

            if ($problema) {
                $errores[] = "Linea {$linea}: {$problema}";
                continue;
            }

            $vistos[$codigo] = $linea;
            $filas[] = [
                'codigo' => $codigo,
                'descripcion' => $descripcion,
                'sexo_aplica' => in_array($sexo, ['M', 'F'], true) ? $sexo : null,
                'edad_minima' => $min === '' ? null : (int) $min,
                'edad_maxima' => $max === '' ? null : (int) $max,
            ];
        }
        fclose($fh);

        foreach (array_slice($errores, 0, 50) as $e) {
            $this->warn($e);
        }
        if (count($errores) > 50) {
            $this->warn('... y '.(count($errores) - 50).' errores mas.');
        }

        $existentes = Cie10::whereIn('codigo', array_column($filas, 'codigo'))->count();
        $this->info(sprintf('Validas: %d (nuevas: %d, actualizadas: %d). Con error: %d.', count($filas), count($filas) - $existentes, $existentes, count($errores)));

        if ($this->option('simular')) {
            $this->info('Simulacion: no se guardo nada.');

            return $errores ? self::FAILURE : self::SUCCESS;
        }

        if ($errores) {
            $this->error('No se importo nada: corrige los errores y vuelve a ejecutar (la carga es todo o nada).');

            return self::FAILURE;
        }

        DB::transaction(function () use ($filas): void {
            $ahora = now();
            foreach (array_chunk($filas, 500) as $lote) {
                Cie10::upsert(
                    array_map(fn ($f) => $f + ['activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora], $lote),
                    ['codigo'],
                    ['descripcion', 'sexo_aplica', 'edad_minima', 'edad_maxima', 'updated_at'],
                );
            }
        });

        Auditoria::registrar(AccionAuditoria::CARGA_MASIVA, 'cie10', 0, [
            'filas' => count($filas),
            'nuevas' => count($filas) - $existentes,
            'actualizadas' => $existentes,
        ]);

        $this->info('Catalogo CIE-10 actualizado.');

        return self::SUCCESS;
    }
}
