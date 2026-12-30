<?php

namespace App\Domain\Documents;

use App\Models\DocumentBlock;
use App\Models\ReportVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DocumentBlockPersister
{
    private const INSERT_CHUNK_SIZE = 200;

    public function __construct(
        private readonly DocxExtractor $extractor = new DocxExtractor(),
    ) {}

    /**
     * Mengekstrak file DOCX milik sebuah ReportVersion lalu menyimpan bloknya
     * ke tabel document_blocks secara atomik.
     */
    public function extractAndPersist(ReportVersion $reportVersion): DocxExtractionResult
    {
        $disk = Storage::disk($reportVersion->storage_disk);

        if (! $disk->exists($reportVersion->docx_path)) {
            throw new RuntimeException('File DOCX pada private storage tidak ditemukan.');
        }

        $absolutePath = $disk->path($reportVersion->docx_path);
        $result = $this->extractor->extract($absolutePath);

        $this->persist($reportVersion, $result);

        return $result;
    }

    /**
     * Menyimpan hasil ekstraksi ke document_blocks secara idempoten.
     */
    public function persist(ReportVersion $reportVersion, DocxExtractionResult $result): int
    {
        return DB::transaction(function () use ($reportVersion, $result): int {
            DocumentBlock::query()
                ->where('report_version_id', $reportVersion->id)
                ->delete();

            if ($result->blocks === []) {
                return 0;
            }

            $now = now();
            $rows = [];

            foreach ($result->blocks as $block) {
                $metadata = $block['format_metadata'] ?? null;

                $rows[] = [
                    'report_version_id' => $reportVersion->id,
                    'parent_block_id' => null,
                    'block_order' => (int) $block['block_order'],
                    'block_type' => mb_substr((string) $block['block_type'], 0, 30, 'UTF-8'),
                    'section_code' => $this->truncateNullable($block['section_code'] ?? null, 40, false),
                    'section_title' => $this->truncateNullable($block['section_title'] ?? null, 200),
                    'subsection_code' => $this->truncateNullable($block['subsection_code'] ?? null, 40, false),
                    'subsection_title' => $this->truncateNullable($block['subsection_title'] ?? null, 200),
                    'paragraph_code' => $this->truncateNullable($block['paragraph_code'] ?? null, 30, false),
                    'text_content' => $block['text_content'] ?? null,
                    'style_name' => $this->truncateNullable($block['style_name'] ?? null, 120),
                    'format_metadata' => $metadata !== null ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
                    'page_number' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, self::INSERT_CHUNK_SIZE) as $chunk) {
                DocumentBlock::query()->insert($chunk);
            }

            return count($rows);
        });
    }

    private function truncateNullable(mixed $value, int $maxLength, bool $appendEllipsis = true): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (mb_strlen($trimmed, 'UTF-8') <= $maxLength) {
            return $trimmed;
        }

        if (! $appendEllipsis) {
            return mb_substr($trimmed, 0, $maxLength, 'UTF-8');
        }

        return rtrim(mb_substr($trimmed, 0, max(1, $maxLength - 1), 'UTF-8')).'…';
    }
}