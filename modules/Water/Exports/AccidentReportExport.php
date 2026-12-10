<?php

namespace Modules\Water\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AccidentReportExport implements FromArray, WithHeadings, WithStyles, ShouldAutoSize, WithTitle
{
    public function __construct(
        protected array $items,
        protected int $totalCount,
    ) {}

    public function array(): array
    {
        $rows = array_map(fn ($item) => [
            $item['row_no'],
            $item['name'],
            $item['loss_count'],
        ], $this->items);

        $rows[] = ['', 'Jami', $this->totalCount];

        return $rows;
    }

    public function headings(): array
    {
        return ['№', 'Hudud', 'Avariyalar soni'];
    }

    public function title(): string
    {
        return 'Avariyalar soni';
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = count($this->items) + 2; // sarlavha + ma'lumotlar + Jami
        $range = "A1:C{$lastRow}";

        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("A1:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C1:C{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        return [
            1 => [
                'font' => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
            $lastRow => ['font' => ['bold' => true]],
        ];
    }
}
