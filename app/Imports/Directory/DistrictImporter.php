<?php

namespace App\Imports\Directory;

use App\Models\District;

/**
 * PPD. Columns: negeri, ppd (required); kod_ppd (optional).
 * Matched on state + PPD name, case-insensitively.
 */
class DistrictImporter extends DirectoryImporter
{
    private StateResolver $states;

    /** @var array<string, District> keyed by "stateId|NAME" */
    private array $districts = [];

    /** @var array<string, int> district id keyed by code */
    private array $codes = [];

    /** @var array<string, int> */
    private array $seen = [];

    public function requiredColumns(): array
    {
        return ['negeri', 'ppd'];
    }

    public function optionalColumns(): array
    {
        return ['kod_ppd'];
    }

    /**
     * Upper-case PPD name without a "PPD" / "Pejabat Pendidikan Daerah" prefix.
     */
    public static function normalizeName(string $name): string
    {
        return (string) preg_replace('/^(?:PEJABAT PENDIDIKAN DAERAH|PPD)\s+/u', '', self::key($name));
    }

    protected function prepare(ImportResult $result): void
    {
        $this->states = new StateResolver;

        foreach (District::query()->get() as $district) {
            $this->districts[$district->state_id.'|'.$district->name] = $district;

            if ($district->code !== null) {
                $this->codes[$district->code] = $district->id;
            }
        }
    }

    protected function importRow(array $row, int $line, ImportResult $result): void
    {
        $stateValue = $this->value($row, 'negeri');
        $nameValue = $this->value($row, 'ppd');

        if ($stateValue === null || $nameValue === null) {
            $result->error($line, 'negeri and ppd are required.');

            return;
        }

        $stateId = $this->states->resolve($stateValue);

        if ($stateId === null) {
            $result->error($line, "Unknown negeri \"{$stateValue}\".");

            return;
        }

        $name = self::normalizeName($nameValue);
        $key = $stateId.'|'.$name;

        if (isset($this->seen[$key])) {
            $result->error($line, "Duplicate PPD \"{$name}\" (already on row {$this->seen[$key]}).");

            return;
        }

        $this->seen[$key] = $line;
        $district = $this->districts[$key] ?? new District(['state_id' => $stateId, 'name' => $name]);

        if (array_key_exists('kod_ppd', $row)) {
            $code = $this->value($row, 'kod_ppd');
            $code = $code === null ? null : self::key($code);

            if ($code !== null && isset($this->codes[$code]) && $this->codes[$code] !== $district->id) {
                $result->error($line, "kod_ppd \"{$code}\" is already used by another PPD.");

                return;
            }

            $district->code = $code;
        }

        $this->save($district, $result);
        $this->districts[$key] = $district;

        if ($district->code !== null) {
            $this->codes[$district->code] = $district->id;
        }
    }
}
