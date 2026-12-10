<?php

namespace App\Imports\Directory;

use App\Models\District;
use App\Models\School;

/**
 * Schools. Matched on kod_sekolah.
 *
 * Required: kod_sekolah, nama_sekolah, negeri, ppd.
 * Optional: peringkat, jenis, alamat, poskod, bandar, latitud, longitud, aktif.
 *
 * A PPD that does not exist yet is created under the school's state, and
 * listed in the result notes so it can be checked for typos.
 */
class SchoolImporter extends DirectoryImporter
{
    /** Rough bounding box of Malaysia, to catch swapped or mistyped coordinates. */
    private const LAT_MIN = 0.5;

    private const LAT_MAX = 7.6;

    private const LNG_MIN = 99.5;

    private const LNG_MAX = 119.5;

    private StateResolver $states;

    /** @var array<string, District> keyed by "stateId|NAME" */
    private array $districts = [];

    /** @var array<string, School> keyed by code */
    private array $schools = [];

    /** @var array<string, int> */
    private array $seen = [];

    /** @var list<string> */
    private array $createdDistricts = [];

    public function requiredColumns(): array
    {
        return ['kod_sekolah', 'nama_sekolah', 'negeri', 'ppd'];
    }

    public function optionalColumns(): array
    {
        return ['peringkat', 'jenis', 'alamat', 'poskod', 'bandar', 'latitud', 'longitud', 'aktif'];
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $code));
    }

    protected function prepare(ImportResult $result): void
    {
        $this->states = new StateResolver;

        foreach (District::query()->get() as $district) {
            $this->districts[$district->state_id.'|'.$district->name] = $district;
        }

        foreach (School::query()->get() as $school) {
            $this->schools[$school->code] = $school;
        }
    }

    protected function importRow(array $row, int $line, ImportResult $result): void
    {
        $codeValue = $this->value($row, 'kod_sekolah');
        $name = $this->value($row, 'nama_sekolah');
        $stateValue = $this->value($row, 'negeri');
        $districtValue = $this->value($row, 'ppd');

        if ($codeValue === null || $name === null || $stateValue === null || $districtValue === null) {
            $result->error($line, 'kod_sekolah, nama_sekolah, negeri and ppd are required.');

            return;
        }

        $code = self::normalizeCode($codeValue);

        if (! preg_match('/^[A-Z0-9]{4,20}$/', $code)) {
            $result->error($line, "kod_sekolah \"{$codeValue}\" is not a valid school code.");

            return;
        }

        if (isset($this->seen[$code])) {
            $result->error($line, "Duplicate kod_sekolah {$code} (already on row {$this->seen[$code]}).");

            return;
        }

        $this->seen[$code] = $line;

        $stateId = $this->states->resolve($stateValue);

        if ($stateId === null) {
            $result->error($line, "Unknown negeri \"{$stateValue}\".");

            return;
        }

        $attributes = [
            'name' => $name,
            'state_id' => $stateId,
        ];

        foreach (['peringkat' => 'level', 'jenis' => 'type', 'alamat' => 'address', 'bandar' => 'city'] as $column => $attribute) {
            if (array_key_exists($column, $row)) {
                $value = $this->value($row, $column);
                $attributes[$attribute] = $column === 'peringkat' && $value !== null ? mb_strtolower($value) : $value;
            }
        }

        if (array_key_exists('poskod', $row)) {
            $postcode = $this->value($row, 'poskod');

            // Excel drops leading zeros (e.g. Perlis 01000 becomes 1000).
            if ($postcode !== null && ctype_digit($postcode) && strlen($postcode) < 5) {
                $postcode = str_pad($postcode, 5, '0', STR_PAD_LEFT);
            }

            $attributes['postcode'] = $postcode;
        }

        if (array_key_exists('latitud', $row) || array_key_exists('longitud', $row)) {
            $coordinates = $this->parseCoordinates($row, $line, $result);

            if ($coordinates === false) {
                return;
            }

            [$attributes['latitude'], $attributes['longitude']] = $coordinates;
        }

        if (array_key_exists('aktif', $row) && $this->value($row, 'aktif') !== null) {
            $active = $this->parseBool((string) $this->value($row, 'aktif'), 'aktif', $line, $result);

            if ($active === null) {
                return;
            }

            $attributes['is_active'] = $active;
        }

        $attributes['district_id'] = $this->district($stateId, $districtValue)->id;

        $school = $this->schools[$code] ?? new School(['code' => $code, 'is_active' => true]);
        $school->fill($attributes);

        $this->save($school, $result);
        $this->schools[$code] = $school;
    }

    protected function finish(ImportResult $result): void
    {
        if ($this->createdDistricts !== []) {
            $result->note(count($this->createdDistricts).' new PPD created (check for typos): '.implode(', ', $this->createdDistricts).'.');
        }
    }

    private function district(int $stateId, string $value): District
    {
        $name = DistrictImporter::normalizeName($value);
        $key = $stateId.'|'.$name;

        if (! isset($this->districts[$key])) {
            $this->districts[$key] = District::query()->create(['state_id' => $stateId, 'name' => $name]);
            $this->createdDistricts[] = $name;
        }

        return $this->districts[$key];
    }

    /**
     * @param  array<string, string>  $row
     * @return array{0: string|null, 1: string|null}|false
     */
    private function parseCoordinates(array $row, int $line, ImportResult $result): array|false
    {
        $lat = $this->value($row, 'latitud');
        $lng = $this->value($row, 'longitud');

        if ($lat === null && $lng === null) {
            return [null, null];
        }

        if ($lat === null || $lng === null || ! is_numeric($lat) || ! is_numeric($lng)) {
            $result->error($line, 'latitud and longitud must both be numbers, or both be blank.');

            return false;
        }

        if ((float) $lat < self::LAT_MIN || (float) $lat > self::LAT_MAX || (float) $lng < self::LNG_MIN || (float) $lng > self::LNG_MAX) {
            $result->error($line, "Coordinates ({$lat}, {$lng}) are outside Malaysia. Are latitud and longitud swapped?");

            return false;
        }

        return [$lat, $lng];
    }
}
