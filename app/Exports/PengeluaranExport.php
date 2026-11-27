<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;

class PengeluaranExport extends ModernArrayExport implements WithColumnFormatting, WithColumnWidths
{
    public function columnFormats(): array
    {
        return [
            'E' => '"Rp" #,##0',
            'G' => '0.000',
            'I' => '"Rp" #,##0',
            'J' => '"Rp" #,##0',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'F' => 24,
            'G' => 12,
            'H' => 20,
            'I' => 18,
            'J' => 18,
        ];
    }
}
