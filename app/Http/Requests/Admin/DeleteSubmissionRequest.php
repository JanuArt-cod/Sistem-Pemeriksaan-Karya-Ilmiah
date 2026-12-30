<?php

namespace App\Http\Requests\Admin;

use App\Models\Submission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DeleteSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'confirm_reference' => strtoupper(trim((string) $this->input('confirm_reference', ''))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'confirm_reference' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm_reference.required' => 'Ketik nomor referensi pengajuan untuk mengonfirmasi penghapusan permanen.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $submission = $this->route('submission');

                if (! $submission instanceof Submission) {
                    $validator->errors()->add('confirm_reference', 'Pengajuan tidak valid.');

                    return;
                }

                $expected = strtoupper($submission->reference_number);
                $provided = (string) $this->input('confirm_reference', '');

                if (! hash_equals($expected, $provided)) {
                    $validator->errors()->add('confirm_reference', 'Nomor referensi konfirmasi tidak cocok dengan pengajuan ini.');
                }
            },
        ];
    }
}