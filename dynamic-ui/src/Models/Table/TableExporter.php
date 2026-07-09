<?php

namespace AriyaTech\DynamicUI\Models\Table;

use AriyaTech\DynamicUI\Support\TableExcelExport;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Exports a {@see DynamicTable}'s visible columns + the given rows to an `.xlsx`
 * download (via maatwebsite/excel). Cell values are read by each column's
 * `display_key` (`data_get`), so a row can be an Eloquent model OR a resource array.
 */
class TableExporter {

    public static function download(DynamicTable $table, iterable $rows, string $filename = 'export.xlsx'): BinaryFileResponse
    {
        $columns = $table->exportableColumns();
        $headings = array_map(fn (TableColumn $column) => (string) ($column->display_name ?? $column->search_key), $columns);

        $data = [];
        foreach ($rows as $row)
        {
            $line = [];
            foreach ($columns as $column)
            {
                $line[] = self::value($row, $column);
            }
            $data[] = $line;
        }

        return Excel::download(new TableExcelExport($headings, $data), $filename);
    }

    private static function value(mixed $row, TableColumn $column): mixed
    {
        $value = data_get($row, $column->display_key ?? $column->search_key);

        return is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
    }
}
