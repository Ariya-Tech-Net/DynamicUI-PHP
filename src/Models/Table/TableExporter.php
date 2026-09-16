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

        // A linked primary column (§3.3.2) holds ColumnActions, not text. Its LABEL is
        // the text the table displays, so that is what belongs in the sheet — the
        // json_encode fallback below would otherwise write a blob of markup metadata
        // into the one column a reader identifies the row by.
        if (is_array($value) && ($label = self::actionLabels($value)) !== null)
        {
            return $label;
        }

        return is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
    }

    /**
     * The joined labels of an action-shaped cell, or null when the value is an ordinary
     * array (a list of tags, a translations map) that should serialise as before.
     *
     * A cell is action-shaped when every entry is an array carrying `link` or
     * `emitName` — the two keys that only ever appear on a {@see ColumnAction}.
     */
    private static function actionLabels(array $value): ?string
    {
        if ($value === [])
        {
            return null;
        }

        $labels = [];
        foreach ($value as $entry)
        {
            if (!is_array($entry) || !array_key_exists('link', $entry) && !array_key_exists('emitName', $entry))
            {
                return null;
            }
            if (isset($entry['label']) && $entry['label'] !== '')
            {
                $labels[] = (string) $entry['label'];
            }
        }

        // Action-shaped but label-less (an icon-only actions column): nothing to export.
        return $labels === [] ? '' : implode(', ', $labels);
    }
}
