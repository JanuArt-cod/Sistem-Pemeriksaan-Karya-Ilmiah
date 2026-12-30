<?php

namespace App\Http\Requests\Admin\Juknis;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DuplicateJuknisVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'version_number' => trim((string) $this->input('version_number', '')),
            'title' => trim((string) $this->input('title', '')),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'version_number' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/',
                Rule::unique('juknis_versions', 'version_number'),
            ],
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'version_number.required' => 'Nomor versi baru wajib diisi.',
            'version_number.max' => 'Nomor versi juknis maksimal 30 karakter.',
            'version_number.regex' => 'Nomor versi hanya boleh memakai huruf, angka, titik (.), garis hubung (-), atau garis bawah (_).',
            'version_number.unique' => 'Nomor versi tersebut sudah digunakan.',
            'title.required' => 'Judul versi baru wajib diisi.',
            'title.max' => 'Judul pedoman maksimal 200 karakter.',
            'notes.max' => 'Catatan versi maksimal 5.000 karakter.',
        ];
    }

    /**
     * @return array{version_number: string, title: string, notes: ?string}
     */
    public function versionData(): array
    {
        $validated = $this->validated();

        return [
            'version_number' => (string) $validated['version_number'],
            'title' => (string) $validated['title'],
            'notes' => isset($validated['notes']) ? (string) $validated['notes'] : null,
        ];
    }
}