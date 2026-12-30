<?php

namespace App\Enums;

enum JuknisVersionStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Active => 'Aktif',
            self::Archived => 'Arsip',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-amber-100 text-amber-900 ring-amber-300',
            self::Active => 'bg-emerald-100 text-emerald-900 ring-emerald-300',
            self::Archived => 'bg-slate-200 text-slate-700 ring-slate-300',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }
}