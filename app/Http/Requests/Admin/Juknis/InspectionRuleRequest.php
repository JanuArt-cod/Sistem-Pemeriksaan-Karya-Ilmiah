<?php

namespace App\Http\Requests\Admin\Juknis;

use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleSeverity;
use App\Models\InspectionRule;
use App\Models\JuknisVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use JsonException;

class InspectionRuleRequest extends FormRequest
{
    private ?array $decodedParameters = null;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'rule_code' => strtoupper(trim((string) $this->input('rule_code', ''))),
            'title' => trim((string) $this->input('title', '')),
            'target_section' => trim((string) $this->input('target_section', '')),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $version = $this->route('juknisVersion');
        $rule = $this->route('rule');

        $uniqueCode = Rule::unique('inspection_rules', 'rule_code')
            ->where(static function ($query) use ($version): void {
                $query->where(
                    'juknis_version_id',
                    $version instanceof JuknisVersion ? $version->getKey() : 0
                );
            });

        if ($rule instanceof InspectionRule) {
            $uniqueCode->ignore($rule->getKey());
        }

        return [
            'rule_code' => [
                'required',
                'string',
                'max:40',
                'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                $uniqueCode,
            ],
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', Rule::in(InspectionRuleCategory::values())],
            'check_method' => ['required', 'string', Rule::in(InspectionRuleCheckMethod::values())],
            'target_section' => ['nullable', 'string', 'max:100'],
            'rule_definition' => ['required', 'string', 'max:5000'],
            'parameters_json' => ['nullable', 'string', 'max:20000'],
            'failure_message' => ['nullable', 'string', 'max:3000'],
            'suggestion_template' => ['nullable', 'string', 'max:3000'],
            'severity' => ['required', 'string', Rule::in(InspectionRuleSeverity::values())],
            'is_enabled' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $raw = trim((string) $this->input('parameters_json', ''));

                if ($raw === '') {
                    $this->decodedParameters = null;

                    return;
                }

                try {
                    $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    $validator->errors()->add(
                        'parameters_json',
                        'Format parameter JSON tidak valid. Pastikan tanda kutip ganda, koma, dan kurung sudah benar.'
                    );

                    return;
                }

                if (! is_array($decoded)) {
                    $validator->errors()->add(
                        'parameters_json',
                        'Parameter JSON harus berupa objek {...} atau array [...].'
                    );

                    return;
                }

                $this->decodedParameters = $decoded;
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rule_code.required' => 'Kode aturan wajib diisi.',
            'rule_code.max' => 'Kode aturan maksimal 40 karakter.',
            'rule_code.regex' => 'Kode aturan hanya boleh berisi huruf kapital, angka, garis hubung (-), atau garis bawah (_).',
            'rule_code.unique' => 'Kode aturan tersebut sudah dipakai pada versi juknis ini.',
            'title.required' => 'Judul aturan wajib diisi.',
            'title.max' => 'Judul aturan maksimal 200 karakter.',
            'category.required' => 'Kategori aturan wajib dipilih.',
            'category.in' => 'Kategori aturan tidak dikenali.',
            'check_method.required' => 'Metode pemeriksaan wajib dipilih.',
            'check_method.in' => 'Metode pemeriksaan tidak dikenali.',
            'target_section.max' => 'Target bagian/BAB maksimal 100 karakter.',
            'rule_definition.required' => 'Definisi aturan wajib diisi.',
            'rule_definition.max' => 'Definisi aturan maksimal 5.000 karakter.',
            'parameters_json.max' => 'Parameter JSON maksimal 20.000 karakter.',
            'failure_message.max' => 'Template pesan temuan maksimal 3.000 karakter.',
            'suggestion_template.max' => 'Template saran perbaikan maksimal 3.000 karakter.',
            'severity.required' => 'Tingkat prioritas wajib dipilih.',
            'severity.in' => 'Tingkat prioritas tidak dikenali.',
            'sort_order.integer' => 'Urutan tampil harus berupa angka bulat.',
            'sort_order.min' => 'Urutan tampil minimal 0.',
            'sort_order.max' => 'Urutan tampil maksimal 99.999.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedRuleData(): array
    {
        $validated = $this->validated();

        return [
            'rule_code' => (string) $validated['rule_code'],
            'title' => (string) $validated['title'],
            'category' => (string) $validated['category'],
            'check_method' => (string) $validated['check_method'],
            'target_section' => isset($validated['target_section']) ? (string) $validated['target_section'] : null,
            'rule_definition' => (string) $validated['rule_definition'],
            'parameters' => $this->decodedParameters,
            'failure_message' => isset($validated['failure_message']) ? (string) $validated['failure_message'] : null,
            'suggestion_template' => isset($validated['suggestion_template']) ? (string) $validated['suggestion_template'] : null,
            'severity' => (string) $validated['severity'],
            'is_enabled' => $this->boolean('is_enabled'),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }
}