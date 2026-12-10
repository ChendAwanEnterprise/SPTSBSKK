<?php

namespace App\Imports\Directory;

use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Base for directory importers.
 *
 * Rules shared by every importer:
 * - Idempotent: rows are matched on a natural key and updated, never duplicated.
 * - All or nothing: if any row has an error, nothing is saved.
 * - Dry run by default: changes are only saved when $commit is true.
 * - An optional column that is missing from the file leaves existing values
 *   alone. A column that is present but blank clears the value.
 */
abstract class DirectoryImporter
{
    /**
     * Columns that must be present in the header row.
     *
     * @return list<string>
     */
    abstract public function requiredColumns(): array;

    /**
     * Optional columns the importer understands (for templates and help text).
     *
     * @return list<string>
     */
    abstract public function optionalColumns(): array;

    /**
     * @param  array<string, string>  $row
     */
    abstract protected function importRow(array $row, int $line, ImportResult $result): void;

    /**
     * Load lookup maps before the first row.
     */
    protected function prepare(ImportResult $result): void {}

    /**
     * Report anything after the last row (e.g. records created as a side effect).
     */
    protected function finish(ImportResult $result): void {}

    public function import(string $path, bool $commit = false): ImportResult
    {
        $result = new ImportResult;

        DB::beginTransaction();

        try {
            $this->prepare($result);
            $headerChecked = false;

            foreach (SpreadsheetReader::rows($path) as $line => $row) {
                if (! $headerChecked) {
                    $missing = array_values(array_diff($this->requiredColumns(), array_keys($row)));

                    if ($missing !== []) {
                        $result->error(1, 'Missing required column(s): '.implode(', ', $missing).'.');

                        break;
                    }

                    $headerChecked = true;
                }

                $this->importRow($row, $line, $result);
            }

            if (! $headerChecked && ! $result->hasErrors()) {
                $result->note('The file has no data rows.');
            }

            $this->finish($result);

            if ($commit && ! $result->hasErrors()) {
                DB::commit();
                $result->committed = true;
            } else {
                DB::rollBack();
            }
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $result;
    }

    protected function save(Model $model, ImportResult $result): void
    {
        if (! $model->exists) {
            $model->save();
            $result->created++;
        } elseif ($model->isDirty()) {
            $model->save();
            $result->updated++;
        } else {
            $result->unchanged++;
        }
    }

    /**
     * The trimmed value of a column, or null when blank.
     *
     * @param  array<string, string>  $row
     */
    protected function value(array $row, string $column): ?string
    {
        $value = trim($row[$column] ?? '');

        return $value === '' ? null : $value;
    }

    /**
     * Upper-case with single spaces, for case-insensitive matching.
     */
    public static function key(string $value): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }

    /**
     * Parse an "aktif" style column. Returns null (and records an error) when invalid.
     */
    protected function parseBool(string $value, string $column, int $line, ImportResult $result): ?bool
    {
        $normalized = strtolower(trim($value));

        if (in_array($normalized, ['1', 'ya', 'y', 'yes', 'true', 'aktif'], true)) {
            return true;
        }

        if (in_array($normalized, ['0', 'tidak', 't', 'n', 'no', 'false', 'tidak aktif'], true)) {
            return false;
        }

        $result->error($line, "Column {$column}: \"{$value}\" is not a valid yes/no value (use YA or TIDAK).");

        return null;
    }
}
