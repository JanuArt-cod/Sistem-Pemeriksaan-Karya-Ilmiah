<?php

namespace App\Http\Requests\Admin;

use App\Models\AdminComment;
use App\Models\InspectionRun;
use App\Models\ReportVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class GeneratePdfReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'comment_ids' => ['required', 'array', 'min:1'],
            'comment_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'comment_ids.required' => 'Pilih minimal satu komentar pembimbing untuk disertakan ke dalam PDF tambahan.',
            'comment_ids.array' => 'Format pilihan komentar pembimbing tidak valid.',
            'comment_ids.min' => 'Pilih minimal satu komentar pembimbing untuk disertakan ke dalam PDF tambahan.',
            'comment_ids.*.integer' => 'ID komentar harus berupa angka.',
            'comment_ids.*.distinct' => 'Terdapat pilihan komentar pembimbing yang duplikat.',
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

                $commentIds = $this->selectedCommentIds();

                if ($commentIds === []) {
                    $validator->errors()->add(
                        'comment_ids',
                        'Pilih minimal satu komentar pembimbing untuk disertakan ke dalam PDF tambahan.'
                    );

                    return;
                }

                $inspectionRun = $this->route('inspectionRun');
                $reportVersion = $this->route('reportVersion');

                if (! $inspectionRun instanceof InspectionRun || ! $reportVersion instanceof ReportVersion) {
                    $validator->errors()->add('comment_ids', 'Konteks versi laporan atau proses pemeriksaan tidak valid.');

                    return;
                }

                $validCommentCount = AdminComment::query()
                    ->where('report_version_id', $reportVersion->getKey())
                    ->whereIn('id', $commentIds)
                    ->count();

                if ($validCommentCount !== count($commentIds)) {
                    $validator->errors()->add('comment_ids', 'Sebagian komentar yang dipilih tidak termasuk dalam versi laporan ini.');
                }
            },
        ];
    }

    /**
     * Dipertahankan sementara mengembalikan array kosong sampai pemanggil di SubmissionController dibersihkan.
     *
     * @return list<int>
     */
    public function selectedFindingIds(): array
    {
        return [];
    }

    /**
     * @return list<int>
     */
    public function selectedCommentIds(): array
    {
        /** @var list<mixed> $raw */
        $raw = is_array($this->input('comment_ids')) ? $this->input('comment_ids') : [];

        return array_values(array_unique(array_map(static fn (mixed $id): int => (int) $id, $raw)));
    }
}