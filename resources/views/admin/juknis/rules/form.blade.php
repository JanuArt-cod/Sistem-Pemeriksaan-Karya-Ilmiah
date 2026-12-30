@php
    $pageTitle = $isEdit
        ? "Edit Aturan {$rule->rule_code}"
        : "Tambah Aturan — v{$version->version_number}";

    $formAction = $isEdit
        ? route('admin.juknis.rules.update', [$version, $rule])
        : route('admin.juknis.rules.store', $version);

    $selectedCategory = (string) old('category', $rule->category?->value ?? '');
    $selectedMethod = (string) old('check_method', $rule->check_method?->value ?? '');
    $selectedSeverity = (string) old('severity', $rule->severity?->value ?? 'medium');
    $isEnabledValue = (string) old('is_enabled', $rule->is_enabled ? '1' : '0');

    $defaultParametersJson = $rule->parameters !== null
        ? (string) json_encode($rule->parameters, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : '';

    $methodHints = [];
    foreach ($checkMethods as $method) {
        $methodHints[$method->value] = $method->parameterHint();
    }
@endphp

<x-layouts.admin
    title="{{ $pageTitle }}"
    subtitle="Versi draft {{ $version->version_number }} — {{ $version->title }}"
>
    <div class="mb-5">
        <a
            href="{{ route('admin.juknis.show', $version) }}"
            class="inline-flex items-center text-sm font-medium text-teal-700 hover:text-teal-800"
        >
            &larr; Kembali ke detail versi {{ $version->version_number }}
        </a>
    </div>

    <div class="max-w-3xl rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
        <h2 class="text-base font-semibold text-slate-900">
            {{ $isEdit ? 'Perbarui Aturan Pemeriksaan' : 'Aturan Pemeriksaan Baru' }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">
            Aturan ini akan disimpan pada versi draft <strong>{{ $version->version_number }}</strong> dan menjadi acuan mesin pemeriksaan pada fase berikutnya.
        </p>

        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                Mohon periksa kembali kolom yang ditandai merah.
            </div>
        @endif

        <form
            method="POST"
            action="{{ $formAction }}"
            class="mt-6 space-y-5"
            data-selected-method="{{ $selectedMethod }}"
            data-method-hints="{{ json_encode($methodHints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
            x-data="{ checkMethod: '', hints: {}, isSubmitting: false }"
            x-init="checkMethod = $el.dataset.selectedMethod || ''; hints = JSON.parse($el.dataset.methodHints || '{}')"
            @pageshow.window="isSubmitting = false"
            @submit="if (isSubmitting) { $event.preventDefault(); return; } if ($el.checkValidity()) { isSubmitting = true; }"
        >
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                <div>
                    <label for="rule_code" class="block text-sm font-medium text-slate-800">
                        Kode Aturan <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="rule_code"
                        name="rule_code"
                        type="text"
                        value="{{ old('rule_code', $rule->rule_code) }}"
                        maxlength="40"
                        required
                        placeholder="FMT-FONT-01"
                        @error('rule_code') aria-invalid="true" aria-describedby="rule_code-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 font-mono text-sm uppercase text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('rule_code') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                    <p class="mt-1 text-xs text-slate-500">Kapital, angka, -, atau _.</p>
                    @error('rule_code')
                        <p id="rule_code-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="title" class="block text-sm font-medium text-slate-800">
                        Judul Aturan <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="title"
                        name="title"
                        type="text"
                        value="{{ old('title', $rule->title) }}"
                        maxlength="200"
                        required
                        placeholder="Jenis font naskah utama"
                        @error('title') aria-invalid="true" aria-describedby="title-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('title') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                    @error('title')
                        <p id="title-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <label for="category" class="block text-sm font-medium text-slate-800">
                        Kategori <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="category"
                        name="category"
                        required
                        @error('category') aria-invalid="true" aria-describedby="category-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('category') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                        <option value="">-- Pilih kategori --</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->value }}" @selected($selectedCategory === $category->value)>
                                {{ $category->label() }}
                            </option>
                        @endforeach
                    </select>
                    @error('category')
                        <p id="category-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="check_method" class="block text-sm font-medium text-slate-800">
                        Metode Pemeriksaan <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="check_method"
                        name="check_method"
                        required
                        x-model="checkMethod"
                        @error('check_method') aria-invalid="true" aria-describedby="check_method-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('check_method') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                        <option value="">-- Pilih metode --</option>
                        @foreach ($checkMethods as $method)
                            <option value="{{ $method->value }}" @selected($selectedMethod === $method->value)>
                                {{ $method->label() }}
                            </option>
                        @endforeach
                    </select>
                    @error('check_method')
                        <p id="check_method-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <label for="target_section" class="block text-sm font-medium text-slate-800">
                        Target Bagian / BAB (Opsional)
                    </label>
                    <input
                        id="target_section"
                        name="target_section"
                        type="text"
                        value="{{ old('target_section', $rule->target_section) }}"
                        maxlength="100"
                        placeholder="Contoh: BAB II - Visi dan Misi"
                        @error('target_section') aria-invalid="true" aria-describedby="target_section-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('target_section') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                    @error('target_section')
                        <p id="target_section-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="severity" class="block text-sm font-medium text-slate-800">
                        Tingkat Prioritas <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="severity"
                        name="severity"
                        required
                        @error('severity') aria-invalid="true" aria-describedby="severity-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('severity') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                        @foreach ($severities as $severity)
                            <option value="{{ $severity->value }}" @selected($selectedSeverity === $severity->value)>
                                {{ $severity->label() }}
                            </option>
                        @endforeach
                    </select>
                    @error('severity')
                        <p id="severity-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="rule_definition" class="block text-sm font-medium text-slate-800">
                    Definisi Aturan <span class="text-rose-600">*</span>
                </label>
                <textarea
                    id="rule_definition"
                    name="rule_definition"
                    rows="3"
                    maxlength="5000"
                    required
                    placeholder="Jelaskan ketentuan yang diperiksa secara spesifik sesuai dokumen pedoman."
                    @error('rule_definition') aria-invalid="true" aria-describedby="rule_definition-error" @enderror
                    class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('rule_definition') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                >{{ old('rule_definition', $rule->rule_definition) }}</textarea>
                @error('rule_definition')
                    <p id="rule_definition-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="parameters_json" class="block text-sm font-medium text-slate-800">
                    Parameter JSON (Opsional)
                </label>
                <textarea
                    id="parameters_json"
                    name="parameters_json"
                    rows="4"
                    maxlength="20000"
                    placeholder='{"property": "font_name", "expected": "Times New Roman"}'
                    @error('parameters_json') aria-invalid="true" aria-describedby="parameters_json-error" @enderror
                    class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 font-mono text-xs text-slate-900 focus:outline-none focus:ring-2 sm:text-sm {{ $errors->has('parameters_json') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                >{{ old('parameters_json', $defaultParametersJson) }}</textarea>
                <p class="mt-1 text-xs text-slate-500" x-text="hints[checkMethod] || 'Opsional. Bila diisi, gunakan format JSON objek {...} atau array [...].'">
                    Opsional. Bila diisi, gunakan format JSON objek {...} atau array [...].
                </p>
                @error('parameters_json')
                    <p id="parameters_json-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <label for="failure_message" class="block text-sm font-medium text-slate-800">
                        Template Pesan Temuan (Opsional)
                    </label>
                    <textarea
                        id="failure_message"
                        name="failure_message"
                        rows="3"
                        maxlength="3000"
                        placeholder="Pesan yang ditampilkan bila dokumen tidak memenuhi aturan."
                        @error('failure_message') aria-invalid="true" aria-describedby="failure_message-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('failure_message') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >{{ old('failure_message', $rule->failure_message) }}</textarea>
                    @error('failure_message')
                        <p id="failure_message-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="suggestion_template" class="block text-sm font-medium text-slate-800">
                        Template Saran Perbaikan (Opsional)
                    </label>
                    <textarea
                        id="suggestion_template"
                        name="suggestion_template"
                        rows="3"
                        maxlength="3000"
                        placeholder="Arahan perbaikan yang jelas dan mudah diikuti siswa."
                        @error('suggestion_template') aria-invalid="true" aria-describedby="suggestion_template-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('suggestion_template') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >{{ old('suggestion_template', $rule->suggestion_template) }}</textarea>
                    @error('suggestion_template')
                        <p id="suggestion_template-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 sm:items-end">
                <div>
                    <label for="sort_order" class="block text-sm font-medium text-slate-800">
                        Urutan Tampil
                    </label>
                    <input
                        id="sort_order"
                        name="sort_order"
                        type="number"
                        min="0"
                        max="99999"
                        value="{{ old('sort_order', $rule->sort_order ?? 10) }}"
                        @error('sort_order') aria-invalid="true" aria-describedby="sort_order-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('sort_order') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                    <p class="mt-1 text-xs text-slate-500">Angka lebih kecil tampil lebih atas.</p>
                    @error('sort_order')
                        <p id="sort_order-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pb-1">
                    <input type="hidden" name="is_enabled" value="0">
                    <label for="is_enabled" class="inline-flex cursor-pointer items-center gap-2.5 text-sm font-medium text-slate-800">
                        <input
                            id="is_enabled"
                            name="is_enabled"
                            type="checkbox"
                            value="1"
                            @checked($isEnabledValue === '1')
                            class="h-4 w-4 rounded border-slate-300 text-teal-700 focus:ring-teal-600"
                        >
                        <span>Aktifkan aturan ini dalam pemeriksaan</span>
                    </label>
                </div>
            </div>

            <div class="flex flex-col-reverse gap-2 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
                <a
                    href="{{ route('admin.juknis.show', $version) }}"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    Batal
                </a>
                <button
                    type="submit"
                    :disabled="isSubmitting"
                    class="inline-flex items-center justify-center rounded-lg bg-teal-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 disabled:cursor-not-allowed disabled:opacity-70"
                >
                    <span x-text="isSubmitting ? 'Menyimpan...' : '{{ $isEdit ? 'Simpan Perubahan' : 'Simpan Aturan' }}'">
                        {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Aturan' }}
                    </span>
                </button>
            </div>
        </form>
    </div>
</x-layouts.admin>