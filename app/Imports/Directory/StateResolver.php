<?php

namespace App\Imports\Directory;

use App\Models\State;

/**
 * Matches the many ways a state is written ("WP Kuala Lumpur",
 * "W.P. KUALA LUMPUR", "Kuala Lumpur", "MY-14", "Penang") to a JPN.
 */
final class StateResolver
{
    /**
     * Common alternative names, mapped to ISO 3166-2:MY codes.
     *
     * @var array<string, string>
     */
    private const ALIASES = [
        'PENANG' => 'MY-07',
        'P PINANG' => 'MY-07',
        'MALACCA' => 'MY-04',
        'N SEMBILAN' => 'MY-05',
        'NEGERI SEMBILAN DARUL KHUSUS' => 'MY-05',
    ];

    /** @var array<string, int> */
    private array $map = [];

    public function __construct()
    {
        $idsByCode = [];

        foreach (State::query()->get(['id', 'code', 'name']) as $state) {
            $idsByCode[$state->code] = $state->id;
            $this->map[self::key($state->code)] = $state->id;
            $this->map[self::key($state->name)] = $state->id;
        }

        foreach (self::ALIASES as $alias => $code) {
            if (isset($idsByCode[$code])) {
                $this->map[self::key($alias)] = $idsByCode[$code];
            }
        }
    }

    public function resolve(string $value): ?int
    {
        return $this->map[self::key($value)] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->map === [];
    }

    public static function key(string $value): string
    {
        $key = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9]+/', ' ', $value)));

        return (string) preg_replace(
            '/^(?:(?:JABATAN PENDIDIKAN NEGERI|JABATAN PENDIDIKAN|JPN|WILAYAH PERSEKUTUAN|W P|WP)\s+)+/',
            '',
            $key,
        );
    }
}
