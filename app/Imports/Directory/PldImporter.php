<?php

namespace App\Imports\Directory;

use App\Models\Pld;
use App\Models\School;
use App\Models\Sport;

/**
 * PLD. Columns: kod_sekolah, sukan (required); kod_pld, aktif (optional).
 * Matched on school + sport. The school and sport must already exist:
 * import schools and sports first, so a typo is reported instead of
 * silently creating a wrong record.
 */
class PldImporter extends DirectoryImporter
{
    /** @var array<string, int> school id keyed by code */
    private array $schools = [];

    /** @var array<string, int> sport id keyed by upper-case name and by code */
    private array $sports = [];

    /** @var array<string, Pld> keyed by "schoolId|sportId" */
    private array $plds = [];

    /** @var array<string, int> pld id keyed by code */
    private array $codes = [];

    /** @var array<string, int> */
    private array $seen = [];

    public function requiredColumns(): array
    {
        return ['kod_sekolah', 'sukan'];
    }

    public function optionalColumns(): array
    {
        return ['kod_pld', 'aktif'];
    }

    protected function prepare(ImportResult $result): void
    {
        $this->schools = School::query()->pluck('id', 'code')->all();

        foreach (Sport::query()->get(['id', 'code', 'name']) as $sport) {
            $this->sports[self::key($sport->name)] = $sport->id;

            if ($sport->code !== null) {
                $this->sports[self::key($sport->code)] = $sport->id;
            }
        }

        foreach (Pld::query()->get() as $pld) {
            $this->plds[$pld->school_id.'|'.$pld->sport_id] = $pld;

            if ($pld->code !== null) {
                $this->codes[$pld->code] = $pld->id;
            }
        }
    }

    protected function importRow(array $row, int $line, ImportResult $result): void
    {
        $schoolValue = $this->value($row, 'kod_sekolah');
        $sportValue = $this->value($row, 'sukan');

        if ($schoolValue === null || $sportValue === null) {
            $result->error($line, 'kod_sekolah and sukan are required.');

            return;
        }

        $schoolCode = SchoolImporter::normalizeCode($schoolValue);
        $schoolId = $this->schools[$schoolCode] ?? null;
        $sportId = $this->sports[self::key($sportValue)] ?? null;

        if ($schoolId === null) {
            $result->error($line, "Unknown kod_sekolah {$schoolCode}. Import schools first.");

            return;
        }

        if ($sportId === null) {
            $result->error($line, "Unknown sukan \"{$sportValue}\". Import sports first.");

            return;
        }

        $key = $schoolId.'|'.$sportId;

        if (isset($this->seen[$key])) {
            $result->error($line, "Duplicate PLD for {$schoolCode} / {$sportValue} (already on row {$this->seen[$key]}).");

            return;
        }

        $this->seen[$key] = $line;
        $pld = $this->plds[$key] ?? new Pld(['school_id' => $schoolId, 'sport_id' => $sportId, 'is_active' => true]);

        if (array_key_exists('kod_pld', $row)) {
            $code = $this->value($row, 'kod_pld');
            $code = $code === null ? null : self::key($code);

            if ($code !== null && isset($this->codes[$code]) && $this->codes[$code] !== $pld->id) {
                $result->error($line, "kod_pld \"{$code}\" is already used by another PLD.");

                return;
            }

            $pld->code = $code;
        }

        if (array_key_exists('aktif', $row) && $this->value($row, 'aktif') !== null) {
            $active = $this->parseBool((string) $this->value($row, 'aktif'), 'aktif', $line, $result);

            if ($active === null) {
                return;
            }

            $pld->is_active = $active;
        }

        $this->save($pld, $result);
        $this->plds[$key] = $pld;

        if ($pld->code !== null) {
            $this->codes[$pld->code] = $pld->id;
        }
    }
}
