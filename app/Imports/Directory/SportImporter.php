<?php

namespace App\Imports\Directory;

use App\Models\Sport;

/**
 * Sports. Columns: nama_sukan (required); kod_sukan, aktif (optional).
 * Matched on kod_sukan when given, otherwise on the name (case-insensitive).
 */
class SportImporter extends DirectoryImporter
{
    /** @var array<string, Sport> keyed by upper-case name */
    private array $byName = [];

    /** @var array<string, Sport> keyed by code */
    private array $byCode = [];

    /** @var array<string, int> */
    private array $seen = [];

    public function requiredColumns(): array
    {
        return ['nama_sukan'];
    }

    public function optionalColumns(): array
    {
        return ['kod_sukan', 'aktif'];
    }

    protected function prepare(ImportResult $result): void
    {
        foreach (Sport::query()->get() as $sport) {
            $this->byName[self::key($sport->name)] = $sport;

            if ($sport->code !== null) {
                $this->byCode[$sport->code] = $sport;
            }
        }
    }

    protected function importRow(array $row, int $line, ImportResult $result): void
    {
        $name = $this->value($row, 'nama_sukan');

        if ($name === null) {
            $result->error($line, 'nama_sukan is required.');

            return;
        }

        $name = (string) preg_replace('/\s+/u', ' ', $name);
        $nameKey = self::key($name);
        $code = array_key_exists('kod_sukan', $row) ? $this->value($row, 'kod_sukan') : null;
        $code = $code === null ? null : self::key($code);

        if (isset($this->seen[$nameKey])) {
            $result->error($line, "Duplicate sport \"{$name}\" (already on row {$this->seen[$nameKey]}).");

            return;
        }

        $this->seen[$nameKey] = $line;

        $sport = ($code !== null ? ($this->byCode[$code] ?? null) : null)
            ?? $this->byName[$nameKey]
            ?? new Sport(['is_active' => true]);

        $owner = $this->byName[$nameKey] ?? null;

        if ($owner !== null && $owner !== $sport) {
            $result->error($line, "The name \"{$name}\" already belongs to another sport.");

            return;
        }

        $sport->name = $name;

        if (array_key_exists('kod_sukan', $row)) {
            $sport->code = $code;
        }

        if (array_key_exists('aktif', $row) && $this->value($row, 'aktif') !== null) {
            $active = $this->parseBool((string) $this->value($row, 'aktif'), 'aktif', $line, $result);

            if ($active === null) {
                return;
            }

            $sport->is_active = $active;
        }

        if ($sport->isDirty('name') && $sport->exists) {
            unset($this->byName[self::key((string) $sport->getOriginal('name'))]);
        }

        $this->save($sport, $result);
        $this->byName[$nameKey] = $sport;

        if ($sport->code !== null) {
            $this->byCode[$sport->code] = $sport;
        }
    }
}
