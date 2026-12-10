<?php

namespace Database\Seeders;

use App\Models\State;
use Illuminate\Database\Seeder;

class StateSeeder extends Seeder
{
    /**
     * The 16 JPN, keyed by ISO 3166-2:MY code. Safe to run more than once.
     *
     * @var array<string, string>
     */
    public const STATES = [
        'MY-01' => 'Johor',
        'MY-02' => 'Kedah',
        'MY-03' => 'Kelantan',
        'MY-04' => 'Melaka',
        'MY-05' => 'Negeri Sembilan',
        'MY-06' => 'Pahang',
        'MY-07' => 'Pulau Pinang',
        'MY-08' => 'Perak',
        'MY-09' => 'Perlis',
        'MY-10' => 'Selangor',
        'MY-11' => 'Terengganu',
        'MY-12' => 'Sabah',
        'MY-13' => 'Sarawak',
        'MY-14' => 'WP Kuala Lumpur',
        'MY-15' => 'WP Labuan',
        'MY-16' => 'WP Putrajaya',
    ];

    public function run(): void
    {
        foreach (self::STATES as $code => $name) {
            State::query()->updateOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
