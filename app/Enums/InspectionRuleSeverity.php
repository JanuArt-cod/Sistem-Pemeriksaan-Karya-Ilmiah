<?php

namespace App\Enums;

enum InspectionRuleSeverity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case Info = 'info';

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Kritis (Wajib)',
            self::High => 'Tinggi (Wajib)',
            self::Medium => 'Sedang (Perhatikan)',
            self::Low => 'Rendah (Perhatikan)',
            self::Info => 'Informasi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Critical, self::High => 'bg-rose-100 text-rose-800 ring-rose-300',
            self::Medium, self::Low => 'bg-amber-100 text-amber-900 ring-amber-300',
            self::Info => 'bg-slate-100 text-slate-700 ring-slate-300',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}