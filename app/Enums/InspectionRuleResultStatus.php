<?php

namespace App\Enums;

enum InspectionRuleResultStatus: string
{
    case Passed = 'passed';
    case Finding = 'finding';
    case NotApplicable = 'not_applicable';
    case NeedsHumanReview = 'needs_human_review';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Passed => 'Lulus',
            self::Finding => 'Temuan',
            self::NotApplicable => 'Tidak Berlaku',
            self::NeedsHumanReview => 'Perlu Verifikasi Pembimbing',
            self::Error => 'Error Evaluasi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Passed => 'bg-emerald-100 text-emerald-900 ring-emerald-300',
            self::Finding => 'bg-rose-100 text-rose-800 ring-rose-300',
            self::NeedsHumanReview => 'bg-amber-100 text-amber-900 ring-amber-300',
            self::NotApplicable => 'bg-slate-100 text-slate-700 ring-slate-300',
            self::Error => 'bg-red-100 text-red-900 ring-red-300',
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