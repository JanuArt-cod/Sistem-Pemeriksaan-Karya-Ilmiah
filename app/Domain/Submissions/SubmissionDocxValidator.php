<?php

namespace App\Domain\Submissions;

use App\Domain\Documents\DocxSecurityInspector;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class SubmissionDocxValidator
{
    public const MAX_FILE_SIZE_BYTES = DocxSecurityInspector::MAX_FILE_SIZE_BYTES;

    public function __construct(
        private readonly DocxSecurityInspector $inspector = new DocxSecurityInspector(),
    ) {}

    /**
     * Memvalidasi file laporan siswa: hanya menerima .docx (bukan .doc/.pdf),
     * maksimal 20 MB, dengan verifikasi struktur arsip OOXML yang aman.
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
    public function validate(UploadedFile $file, string $errorKey = 'document'): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (in_array($extension, ['doc', 'pdf'], true)) {
            $this->inspector->fail(
                'Hanya file laporan berformat .docx yang diterima. Format .doc dan .pdf tidak didukung.',
                $errorKey
            );
        }

        if ($extension !== 'docx') {
            $this->inspector->fail(
                'Hanya file laporan berformat .docx yang diterima.',
                $errorKey
            );
        }

        $fileInfo = $this->inspector->readUploadedFile($file, $errorKey, 'file laporan');

        $canonicalMime = $this->inspector->validateDocxArchive(
            $fileInfo['real_path'],
            $fileInfo['detected_mime'],
            $errorKey,
            'file laporan'
        );

        return [
            'extension' => 'docx',
            'mime_type' => $canonicalMime,
            'file_size_bytes' => $fileInfo['size'],
            'sha256' => $this->inspector->computeSha256($fileInfo['real_path']),
            'safe_original_name' => $this->inspector->sanitizeOriginalName(
                $file->getClientOriginalName(),
                'docx',
                'laporan-pkl'
            ),
        ];
    }
}