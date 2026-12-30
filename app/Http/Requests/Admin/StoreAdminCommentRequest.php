<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdminCommentType;
use App\Models\Finding;
use App\Models\ReportVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAdminCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $findingId = $this->input('finding_id');

        $this->merge([
            'comment_type' => trim((string) $this->input('comment_type', '')),
            'comment_text' => trim((string) $this->input('comment_text', '')),
            'finding_id' => ($findingId === '' || $findingId === null) ? null : $findingId,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'comment_type' => ['required', 'string', Rule::in(AdminCommentType::values())],
            'finding_id' => ['nullable', 'integer'],
            'comment_text' => ['required', 'string', 'min:3', 'max:2000'],
            'include_in_pdf' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'comment_type.required' => 'Pilih jenis catatan pembimbing.',
            'comment_type.in' => 'Jenis catatan pembimbing tidak valid.',
            'finding_id.integer' => 'Referensi temuan tidak valid.',
            'comment_text.required' => 'Isi komentar atau catatan pembimbing wajib diisi.',
            'comment_text.min' => 'Komentar minimal terdiri dari 3 karakter.',
            'comment_text.max' => 'Komentar maksimal 2.000 karakter.',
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

                $type = AdminCommentType::from((string) $this->input('comment_type'));
                $findingId = $this->input('finding_id');

                if ($type === AdminCommentType::General) {
                    if ($findingId !== null) {
                        $validator->errors()->add('finding_id', 'Komentar umum tidak dapat ditautkan ke temuan tertentu.');
                    }

                    return;
                }

                if ($type === AdminCommentType::FindingNote && $findingId === null) {
                    $validator->errors()->add('finding_id', 'Pilih temuan terkonfirmasi yang ingin diberi catatan.');

                    return;
                }

                if ($findingId === null) {
                    return;
                }

                $reportVersion = $this->route('reportVersion');

                if (! $reportVersion instanceof ReportVersion) {
                    $validator->errors()->add('finding_id', 'Versi laporan tidak valid.');

                    return;
                }

                $finding = Finding::query()
                    ->whereKey((int) $findingId)
                    ->whereHas('inspectionRun', static function ($query) use ($reportVersion): void {
                        $query->where('report_version_id', $reportVersion->getKey());
                    })
                    ->first(['id', 'is_ai_indicator']);

                if ($finding === null) {
                    $validator->errors()->add('finding_id', 'Temuan tidak ditemukan pada versi laporan ini.');

                    return;
                }

                if ($type === AdminCommentType::FindingNote && $finding->is_ai_indicator) {
                    $validator->errors()->add('finding_id', 'Gunakan jenis Tinjauan Indikasi AI untuk catatan pada indikasi AI.');
                }

                if ($type === AdminCommentType::AiReview && ! $finding->is_ai_indicator) {
                    $validator->errors()->add('finding_id', 'Tinjauan Indikasi AI hanya dapat ditautkan ke catatan indikasi AI.');
                }
            },
        ];
    }
}