<?php

namespace App\Exports\Concerns;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

trait HasProfessionalExcelPresentation
{
    /** @return null */
    public function styles(Worksheet $sheet): ?array
    {
        $lastColumn = $sheet->getHighestColumn();
        $lastRow = $sheet->getHighestRow();
        $lastColumnIndex = Coordinate::columnIndexFromString($lastColumn);
        $columnWidths = [];

        foreach ($this->headings() as $index => $heading) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $columnWidths[$column] = min(max(mb_strlen((string) $heading) + 6, 16), 42);
        }

        for ($row = 2; $row <= $lastRow; $row++) {
            for ($columnIndex = 1; $columnIndex <= $lastColumnIndex; $columnIndex++) {
                $column = Coordinate::stringFromColumnIndex($columnIndex);
                $value = (string) ($sheet->getCell("{$column}{$row}")->getValue() ?? '');
                $valueLength = $this->longestLineLength($value);
                $columnWidths[$column] = min(max($columnWidths[$column] ?? 16, $valueLength + 2), 42);
            }
        }

        foreach ($columnWidths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$lastColumn}{$lastRow}");
        $sheet->setShowGridlines(true);
        $sheet->getTabColor()->setRGB('17365D');
        $sheet->getDefaultRowDimension()->setRowHeight(-1);
        $sheet->getRowDimension(1)->setRowHeight(36);
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'name' => 'Aptos',
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '17365D'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);

        foreach ($this->headings() as $index => $heading) {
            if (! str_ends_with(trim((string) $heading), '*')) {
                continue;
            }

            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->getStyle("{$column}1")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '9C2C2C'],
                ],
            ]);
        }

        if ($lastRow > 1) {
            $sheet->getStyle("A2:{$lastColumn}{$lastRow}")->applyFromArray([
                'font' => [
                    'name' => 'Aptos',
                    'size' => 10,
                    'color' => ['rgb' => '243247'],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'borders' => [
                    'bottom' => [
                        'borderStyle' => Border::BORDER_HAIR,
                        'color' => ['rgb' => 'DCE3EC'],
                    ],
                ],
            ]);

            for ($row = 2; $row <= $lastRow; $row++) {
                $fieldName = $sheet->getCell("A{$row}")->getValue();

                if (! is_string($fieldName) || ! str_ends_with(trim($fieldName), '*')) {
                    continue;
                }

                $sheet->getStyle("A{$row}:B{$row}")->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'FFF4E5'],
                    ],
                    'font' => [
                        'bold' => true,
                        'color' => ['rgb' => '8A3C12'],
                    ],
                ]);
            }

        }

        $sheet->setSelectedCell('A1');

        return null;
    }

    private function longestLineLength(string $value): int
    {
        $lines = preg_split('/\r\n|\r|\n/', $value) ?: [''];

        return max(array_map(static fn (string $line): int => mb_strlen($line), $lines));
    }
}
