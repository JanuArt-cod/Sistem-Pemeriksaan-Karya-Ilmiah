<?php

namespace App\Enums;

enum SubmissionStatus: string
{
    case Active = 'active';
    case Approved = 'approved';
    case Reopened = 'reopened';
    case Deleting = 'deleting';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Approved => 'Disetujui',
            self::Reopened => 'Dibuka Kembali',
            self::Deleting => 'Sedang Dihapus',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-teal-100 text-teal-900 ring-teal-300',
            self::Approved => 'bg-emerald-100 text-emerald-900 ring-emerald-300',
            self::Reopened => 'bg-amber-100 text-amber-900 ring-amber-300',
            self::Deleting => 'bg-rose-100 text-rose-800 ring-rose-300',
        };
    }

    public function allowsRevisionUpload(): bool
    {
        return in_array($this, [self::Active, self::Reopened], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}