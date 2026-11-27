<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithColumnFormatting;

class PemasukanExport extends ModernArrayExport implements WithColumnFormatting
{
    public function columnFormats(): array
    {
        return [
            'E' => '"Rp" #,##0',
        ];
    }
}
