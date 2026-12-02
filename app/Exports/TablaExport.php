<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Hoja simple de encabezados + filas para los reportes de 4c (planilla mensual e indicadores). */
final class TablaExport implements FromArray, WithHeadings, WithStyles, WithTitle, ShouldAutoSize
{
    use Exportable;

    /**
     * @param  list<string>  $encabezados
     * @param  list<list<string|int|null>>  $filas
     */
    public function __construct(private readonly string $titulo, private readonly array $encabezados, private readonly array $filas)
    {
    }

    public function title(): string
    {
        return mb_substr($this->titulo, 0, 31);
    }

    /** @return list<string> */
    public function headings(): array
    {
        return $this->encabezados;
    }

    /** @return list<list<string|int|null>> */
    public function array(): array
    {
        return $this->filas;
    }

    /** @return array<int|string, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        return [1 => [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
        ]];
    }
}
