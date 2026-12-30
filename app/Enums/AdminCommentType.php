<?php

namespace App\Enums;

enum AdminCommentType: string
{
    case General = 'general';
    case FindingNote = 'finding_note';
    case AiReview = 'ai_review';

    public function label(): string
    {
        return match ($this) {
            self::General => 'Komentar Umum',
            self::FindingNote => 'Catatan Temuan',
            self::AiReview => 'Tinjauan Indikasi AI',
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