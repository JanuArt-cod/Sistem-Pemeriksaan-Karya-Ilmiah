<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

class StoreRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'submission_key' => ['nullable', 'uuid'],
            'document' => ['required', 'file', 'max:20480', 'extensions:docx'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'submission_key.uuid' => 'Penanda formulir tidak valid. Muat ulang halaman lalu coba kembali.',
            'document.required' => 'File laporan revisi (.docx) wajib dipilih.',
            'document.file' => 'File laporan revisi gagal diunggah. Pastikan file valid lalu coba lagi.',
            'document.max' => 'Ukuran file laporan maksimal 20 MB.',
            'document.extensions' => 'Hanya file laporan berformat .docx yang diterima. Format .doc dan .pdf tidak didukung.',
        ];
    }
}