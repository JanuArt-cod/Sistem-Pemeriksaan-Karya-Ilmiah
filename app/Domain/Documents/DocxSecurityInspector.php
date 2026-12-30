<?php

namespace App\Domain\Documents;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

class DocxSecurityInspector
{
    public const MAX_FILE_SIZE_BYTES = 20 * 1024 * 1024; // 20 MB

    private const MAX_ZIP_ENTRIES = 2000;

    private const MAX_MEDIA_FILES = 500;

    private const MAX_UNCOMPRESSED_BYTES = 100 * 1024 * 1024; // 100 MB

    private const MAX_ENTRY_BYTES = 25 * 1024 * 1024; // 25 MB

    private const MAX_COMPRESSION_RATIO = 100.0;

    private const CONTENT_TYPES_INSPECT_BYTES = 131072; // 128 KB

    /**
     * @return array{real_path: string, size: int, detected_mime: string}
     *
     * @throws ValidationException
     */
    public function readUploadedFile(
        UploadedFile $file,
        string $errorKey = 'document',
        string $label = 'file'
    ): array {
        if (! $file->isValid()) {
            $this->fail("Gagal mengunggah {$label}. Silakan coba lagi.", $errorKey);
        }

        $realPath = $file->getRealPath();

        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            $this->fail("File sementara untuk {$label} tidak dapat dibaca.", $errorKey);
        }

        $size = filesize($realPath);

        if ($size === false || $size <= 0) {
            $this->fail("Ukuran {$label} kosong atau tidak valid.", $errorKey);
        }

        if ($size > self::MAX_FILE_SIZE_BYTES) {
            $this->fail("Ukuran {$label} maksimal 20 MB.", $errorKey);
        }

        return [
            'real_path' => $realPath,
            'size' => $size,
            'detected_mime' => $this->detectMimeType($realPath),
        ];
    }

    /**
     * @throws ValidationException
     */
    public function validateDocxArchive(
        string $realPath,
        string $detectedMime,
        string $errorKey = 'document',
        string $label = 'file DOCX'
    ): string {
        $allowedMimes = [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ];

        if (! in_array($detectedMime, $allowedMimes, true)) {
            $this->fail("Isi {$label} tidak sesuai format DOCX yang valid.", $errorKey);
        }

        $handle = fopen($realPath, 'rb');

        if ($handle === false) {
            $this->fail("Tidak dapat membuka {$label} untuk pemeriksaan.", $errorKey);
        }

        try {
            $signature = fread($handle, 4);
        } finally {
            fclose($handle);
        }

        if ($signature === "\xD0\xCF\x11\xE0") {
            $this->fail(
                "Format .doc lama atau {$label} yang dikunci kata sandi tidak didukung. Simpan ulang sebagai .docx tanpa kata sandi.",
                $errorKey
            );
        }

        if ($signature !== "PK\x03\x04") {
            $this->fail("Signature ZIP/OOXML pada {$label} tidak valid.", $errorKey);
        }

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip tidak tersedia.');
        }

        $zip = new ZipArchive();
        $openResult = $zip->open($realPath, ZipArchive::RDONLY);

        if ($openResult !== true) {
            $this->fail("Arsip {$label} rusak atau tidak dapat dibaca.", $errorKey);
        }

        try {
            $entryCount = $zip->numFiles;

            if ($entryCount <= 0 || $entryCount > self::MAX_ZIP_ENTRIES) {
                $this->fail("Struktur arsip {$label} melebihi batas keamanan yang diizinkan.", $errorKey);
            }

            $contentTypesIndex = null;
            $hasMainDocument = false;
            $mediaCount = 0;
            $totalUncompressed = 0;

            for ($i = 0; $i < $entryCount; $i++) {
                $stat = $zip->statIndex($i);

                if ($stat === false || ! isset($stat['name'])) {
                    $this->fail("Salah satu komponen arsip {$label} tidak dapat diperiksa.", $errorKey);
                }

                $rawName = (string) $stat['name'];

                if (str_contains($rawName, "\0")) {
                    $this->fail("Nama komponen di dalam arsip {$label} tidak valid.", $errorKey);
                }

                $normalizedName = str_replace('\\', '/', $rawName);

                if (
                    str_starts_with($normalizedName, '/')
                    || preg_match('/^[a-zA-Z]:/', $normalizedName) === 1
                    || in_array('..', explode('/', $normalizedName), true)
                ) {
                    $this->fail("Arsip {$label} memuat jalur komponen yang tidak aman.", $errorKey);
                }

                $lowerName = strtolower($normalizedName);

                if (
                    str_starts_with($lowerName, 'word/vbaproject.bin')
                    || str_starts_with($lowerName, 'word/vbadata.xml')
                    || (str_ends_with($lowerName, '.bin') && str_contains($lowerName, 'vba'))
                ) {
                    $this->fail("File DOCX yang mengandung macro tidak diizinkan.", $errorKey);
                }

                if (str_starts_with($lowerName, 'word/embeddings/')) {
                    $this->fail("File DOCX dengan objek tertanam (embedded object/OLE) tidak diizinkan.", $errorKey);
                }

                if (str_starts_with($lowerName, 'word/media/') && ! str_ends_with($lowerName, '/')) {
                    $mediaCount++;

                    if ($mediaCount > self::MAX_MEDIA_FILES) {
                        $this->fail("Jumlah gambar/media di dalam {$label} melebihi batas keamanan (maks. 500 file).", $errorKey);
                    }
                }

                $uncompressedSize = max(0, (int) ($stat['size'] ?? 0));
                $compressedSize = max(0, (int) ($stat['comp_size'] ?? 0));

                if ($uncompressedSize > self::MAX_ENTRY_BYTES) {
                    $this->fail("Ukuran salah satu komponen {$label} melebihi batas keamanan.", $errorKey);
                }

                $totalUncompressed += $uncompressedSize;

                if ($totalUncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                    $this->fail("Total ukuran isi arsip {$label} melebihi batas keamanan.", $errorKey);
                }

                if ($uncompressedSize > 1024) {
                    if ($compressedSize === 0 || ($uncompressedSize / $compressedSize) > self::MAX_COMPRESSION_RATIO) {
                        $this->fail("Rasio kompresi arsip {$label} tidak wajar dan ditolak demi keamanan.", $errorKey);
                    }
                }

                if ($lowerName === '[content_types].xml') {
                    $contentTypesIndex = $i;
                }

                if ($lowerName === 'word/document.xml') {
                    $hasMainDocument = true;
                }
            }

            if ($contentTypesIndex === null || ! $hasMainDocument) {
                $this->fail('File bukan dokumen DOCX (OOXML) yang lengkap.', $errorKey);
            }

            $contentTypesXml = $zip->getFromIndex($contentTypesIndex, self::CONTENT_TYPES_INSPECT_BYTES);

            if ($contentTypesXml === false) {
                $this->fail("Metadata komponen [Content_Types].xml pada {$label} tidak dapat dibaca.", $errorKey);
            }

            if (str_contains(strtolower($contentTypesXml), 'macroenabled')) {
                $this->fail('File DOCX yang mengandung macro tidak diizinkan.', $errorKey);
            }
        } finally {
            $zip->close();
        }

        return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    }

    public function computeSha256(string $realPath): string
    {
        $sha256 = hash_file('sha256', $realPath);

        if ($sha256 === false) {
            throw new RuntimeException('Gagal menghitung hash SHA-256 file.');
        }

        return $sha256;
    }

    public function sanitizeOriginalName(
        string $originalName,
        string $extension,
        string $fallbackBase = 'dokumen'
    ): string {
        $base = basename(str_replace('\\', '/', $originalName));
        $base = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '_', $base) ?? '';
        $base = trim($base, " .\t\n\r\0\x0B");

        if ($base === '') {
            return "{$fallbackBase}.{$extension}";
        }

        $nameWithoutExt = pathinfo($base, PATHINFO_FILENAME);
        $nameWithoutExt = trim($nameWithoutExt, ' ._');

        if ($nameWithoutExt === '') {
            return "{$fallbackBase}.{$extension}";
        }

        return Str::limit($nameWithoutExt, 180, '').".{$extension}";
    }

    private function detectMimeType(string $realPath): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            throw new RuntimeException('Ekstensi fileinfo gagal diinisialisasi.');
        }

        $mime = finfo_file($finfo, $realPath);
        unset($finfo);

        return is_string($mime) ? strtolower($mime) : '';
    }

    /**
     * @throws ValidationException
     */
    public function fail(string $message, string $errorKey = 'document'): never
    {
        throw ValidationException::withMessages([
            $errorKey => $message,
        ]);
    }
}