<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithColumnFormatting;

class PengeluaranExport extends ModernArrayExport implements WithColumnFormatting
{
    public function columnFormats(): array
    {
        return [
            'E' => '"Rp" #,##0',
            'G' => '#,##0.###',
            'I' => '"Rp" #,##0',
            'J' => '"Rp" #,##0',
        ];
    }
}
