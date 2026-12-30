<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

class StoreSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'student_name' => $this->collapseWhitespace($this->input('student_name')),
            'class_name' => $this->collapseWhitespace($this->input('class_name')),
            'nis' => $this->collapseWhitespace($this->input('nis')),
            'internship_place' => $this->collapseWhitespace($this->input('internship_place')),
            'whatsapp' => $this->stripPhoneSeparators($this->input('whatsapp')),
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'submission_key' => ['nullable', 'uuid'],
            'student_name' => ['required', 'string', 'min:3', 'max:150'],
            'class_name' => ['required', 'string', 'min:2', 'max:50'],
            'nis' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9.\-\/ ]+$/'],
            'internship_place' => ['required', 'string', 'min:2', 'max:200'],
            'whatsapp' => ['required', 'string', 'max:30', 'regex:/^(?:\+62|62|0)[0-9]{8,14}$/'],
            'document' => ['required', 'file', 'max:20480', 'extensions:docx'],
            'privacy_consent' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'submission_key.uuid' => 'Penanda formulir tidak valid. Muat ulang halaman lalu coba kembali.',
            'student_name.required' => 'Nama lengkap wajib diisi.',
            'student_name.min' => 'Nama lengkap minimal 3 karakter.',
            'student_name.max' => 'Nama lengkap maksimal 150 karakter.',
            'class_name.required' => 'Kelas wajib diisi.',
            'class_name.min' => 'Kelas minimal 2 karakter.',
            'class_name.max' => 'Kelas maksimal 50 karakter.',
            'nis.required' => 'NIS wajib diisi.',
            'nis.min' => 'NIS minimal 3 karakter.',
            'nis.max' => 'NIS maksimal 40 karakter.',
            'nis.regex' => 'NIS hanya boleh berisi huruf, angka, titik, tanda hubung, garis miring, atau spasi.',
            'internship_place.required' => 'Nama tempat PKL wajib diisi.',
            'internship_place.min' => 'Nama tempat PKL minimal 2 karakter.',
            'internship_place.max' => 'Nama tempat PKL maksimal 200 karakter.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.max' => 'Nomor WhatsApp maksimal 30 karakter.',
            'whatsapp.regex' => 'Masukkan nomor WhatsApp yang valid (contoh: 081234567890 atau 6281234567890).',
            'document.required' => 'File laporan (.docx) wajib dipilih.',
            'document.file' => 'File laporan gagal diunggah. Pastikan file valid lalu coba lagi.',
            'document.max' => 'Ukuran file laporan maksimal 20 MB.',
            'document.extensions' => 'Hanya file laporan berformat .docx yang diterima. Format .doc dan .pdf tidak didukung.',
            'privacy_consent.accepted' => 'Silakan centang persetujuan penyimpanan dan pemeriksaan dokumen terlebih dahulu.',
        ];
    }

    private function collapseWhitespace(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $collapsed = preg_replace('/\s+/u', ' ', trim($value));

        return is_string($collapsed) ? $collapsed : trim($value);
    }

    private function stripPhoneSeparators(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $clean = preg_replace('/[\s\-()]+/', '', trim($value));

        return is_string($clean) ? $clean : trim($value);
    }
}