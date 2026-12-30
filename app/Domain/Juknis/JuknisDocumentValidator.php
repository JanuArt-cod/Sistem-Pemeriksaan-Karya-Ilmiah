<?php

namespace App\Domain\Juknis;

use App\Domain\Documents\DocxSecurityInspector;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class JuknisDocumentValidator
{
    public const MAX_FILE_SIZE_BYTES = DocxSecurityInspector::MAX_FILE_SIZE_BYTES;

    public function __construct(
        private readonly DocxSecurityInspector $inspector = new DocxSecurityInspector(),
    ) {}

    /**
     * Memvalidasi file pedoman sumber (PDF atau DOCX) berdasarkan isi sebenarnya,
     * bukan hanya ekstensi atau MIME dari browser.
     *
     * @return array{
     *     extension: string,
     *     mime_type: string,
     *     file_size_bytes: int,
     *     sha256: string,
     *     safe_original_name: string
     * }
     *
     * @throws ValidationException
     */
    public function validate(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['pdf', 'docx'], true)) {
            $this->inspector->fail('Dokumen pedoman hanya menerima format PDF atau DOCX.', 'document');
        }

        $fileInfo = $this->inspector->readUploadedFile($file, 'document', 'file pedoman');

        $canonicalMime = match ($extension) {
            'pdf' => $this->validatePdf($fileInfo['real_path'], $fileInfo['detected_mime']),
            'docx' => $this->inspector->validateDocxArchive(
                $fileInfo['real_path'],
                $fileInfo['detected_mime'],
                'document',
                'file DOCX'
            ),
        };

        return [
            'extension' => $extension,
            'mime_type' => $canonicalMime,
            'file_size_bytes' => $fileInfo['size'],
            'sha256' => $this->inspector->computeSha256($fileInfo['real_path']),
            'safe_original_name' => $this->inspector->sanitizeOriginalName(
                $file->getClientOriginalName(),
                $extension,
                'juknis-pedoman'
            ),
        ];
    }

    /**
     * @throws ValidationException
     */
    private function validatePdf(string $realPath, string $detectedMime): string
    {
        if (! in_array($detectedMime, ['application/pdf', 'application/x-pdf'], true)) {
            $this->inspector->fail('Isi file tidak sesuai format PDF yang valid.', 'document');
        }

        $handle = fopen($realPath, 'rb');

        if ($handle === false) {
            $this->inspector->fail('File PDF tidak dapat dibuka untuk pemeriksaan.', 'document');
        }

        try {
            $signature = fread($handle, 5);
        } finally {
            fclose($handle);
        }

        if ($signature !== '%PDF-') {
            $this->inspector->fail('Signature file PDF tidak valid.', 'document');
        }

        return 'application/pdf';
    }
}