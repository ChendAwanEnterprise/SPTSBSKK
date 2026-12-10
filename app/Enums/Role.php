<?php

namespace App\Enums;

/**
 * System roles (Laporan Seni Bina §2). Each role is limited to a data scope:
 * own records, own school, own state, own pay centre, or national.
 */
enum Role: string
{
    case Jurulatih = 'jurulatih';
    case GuruBesar = 'guru_besar';
    case PenyelarasJpn = 'penyelaras_jpn';
    case Kewangan = 'kewangan';
    case AdminBskk = 'admin_bskk';

    public function label(): string
    {
        return match ($this) {
            self::Jurulatih => 'Jurulatih',
            self::GuruBesar => 'Guru Besar / Pengetua',
            self::PenyelarasJpn => 'Penyelaras JPN',
            self::Kewangan => 'Kewangan JPN/PPD',
            self::AdminBskk => 'Admin BSKK',
        };
    }

    /**
     * Privileged officers must use two-factor authentication.
     */
    public function requiresMfa(): bool
    {
        return in_array($this, [self::PenyelarasJpn, self::Kewangan, self::AdminBskk], true);
    }
}
