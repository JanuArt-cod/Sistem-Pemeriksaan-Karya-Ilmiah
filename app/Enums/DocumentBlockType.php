<?php

namespace App\Enums;

enum DocumentBlockType: string
{
    case Heading = 'heading';
    case Paragraph = 'paragraph';
    case Table = 'table';
    case Image = 'image';
    case PageBreak = 'page_break';
    case Header = 'header';
    case Footer = 'footer';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Heading => 'Judul / Heading',
            self::Paragraph => 'Paragraf',
            self::Table => 'Tabel',
            self::Image => 'Gambar',
            self::PageBreak => 'Pemisah Halaman',
            self::Header => 'Header',
            self::Footer => 'Footer',
            self::Other => 'Lainnya',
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