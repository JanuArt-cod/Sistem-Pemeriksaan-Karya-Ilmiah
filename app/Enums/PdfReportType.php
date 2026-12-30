<?php

namespace App\Enums;

enum PdfReportType: string
{
    case Automatic = 'automatic';
    case AdminUpdated = 'admin_updated';

    public function label(): string
    {
        return match ($this) {
            self::Automatic => 'Otomatis Awal',
            self::AdminUpdated => 'Tambahan Pembimbing',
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