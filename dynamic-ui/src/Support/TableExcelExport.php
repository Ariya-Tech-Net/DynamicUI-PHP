<?php

namespace AriyaTech\DynamicUI\Support;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * maatwebsite/excel export of a table: a header row + ordered data rows.
 * Used by {@see \AriyaTech\DynamicUI\Models\Table\TableExporter}.
 */
class TableExcelExport implements FromArray, WithHeadings {

    public function __construct(
        private array $headings,
        private array $rows,
    ) {
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        return $this->rows;
    }
}
