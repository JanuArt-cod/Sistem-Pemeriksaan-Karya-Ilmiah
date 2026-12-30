<?php

namespace App\Http\Requests\Admin\Juknis;

use Illuminate\Foundation\Http\FormRequest;

class UnlockJuknisVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'unlock_reason' => trim((string) $this->input('unlock_reason', '')),
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'unlock_reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'unlock_reason.required' => 'Alasan membuka kunci versi juknis wajib diisi.',
            'unlock_reason.string' => 'Alasan membuka kunci tidak valid.',
            'unlock_reason.min' => 'Alasan membuka kunci minimal 5 karakter.',
            'unlock_reason.max' => 'Alasan membuka kunci maksimal 500 karakter.',
        ];
    }

    public function unlockReason(): string
    {
        return (string) $this->validated('unlock_reason');
    }
}