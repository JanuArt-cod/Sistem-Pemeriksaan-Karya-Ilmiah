@php
    $hasDuplicateErrors = $errors->hasAny(['version_number', 'title', 'notes']);
    $hasUnlockErrors = $errors->has('unlock_reason');
    $docTypeLabel = $version->mime_type === 'application/pdf' ? 'PDF' : 'DOCX';
    $canActivate = $version->isDraft() && ! $isUsedBySubmissions && $enabledRulesCount > 0;
@endphp

<x-layouts.admin
    :title="'Juknis v'.$version->version_number"
    :subtitle="$version->title"
>
    <div
        x-data="{
            activateModalOpen: false,
            duplicateModalOpen: {{ $hasDuplicateErrors ? 'true' : 'false' }},
            unlockModalOpen: {{ $hasUnlockErrors ? 'true' : 'false' }},
            lockModalOpen: false,
            deleteVersionModalOpen: false,
            deleteRuleModalOpen: false,
            deleteRuleAction: '',
            deleteRuleCode: '',
            copiedHash: false,
            copiedRuleHash: false,
            isSubmittingAction: false,
            openDeleteRule(action, code) {
                this.deleteRuleAction = action;
                this.deleteRuleCode = code;
                this.deleteRuleModalOpen = true;
            },
            async copySha(value, kind = 'doc') {
                if (!navigator.clipboard) return;
                try {
                    await navigator.clipboard.writeText(value);
                    if (kind === 'rule') {
                        this.copiedRuleHash = true;
                        setTimeout(() => this.copiedRuleHash = false, 2000);
                    } else {
                        this.copiedHash = true;
                        setTimeout(() => this.copiedHash = false, 2000);
                    }
                } catch (_) {}
            }
        }"
        @pageshow.window="isSubmittingAction = false"
        @keydown.escape.window="activateModalOpen = false; duplicateModalOpen = false; unlockModalOpen = false; lockModalOpen = false; deleteVersionModalOpen = false; deleteRuleModalOpen = false"
    >
        {{-- Navigasi kembali --}}
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('admin.juknis.index') }}"
                class="inline-flex items-center text-sm font-medium text-teal-700 hover:text-teal-800"
            >
                &larr; Kembali ke daftar juknis
            </a>

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $version->status->badgeClass() }}">
                    Status: {{ $version->status->label() }}
                </span>
                @if ($isUnlocked)
                    <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-900 ring-1 ring-inset ring-amber-300">
                        Kunci Dibuka Sementara
                    </span>
                @elseif ($isEditable)
                    <span class="inline-flex items-center rounded-full bg-teal-50 px-2.5 py-0.5 text-xs font-medium text-teal-800 ring-1 ring-inset ring-teal-200">
                        Dapat Diedit
                    </span>
                @else
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700 ring-1 ring-inset ring-slate-300">
                        Terkunci
                    </span>
                @endif
            </div>
        </div>

        {{-- Peringatan status kunci / kesiapan aktivasi --}}
        @if ($isUnlocked)
            <div role="status" class="mb-6 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                <p class="font-semibold">
                    Kunci versi ini sedang dibuka sementara untuk perbaikan.
                </p>
                <p class="mt-1 text-amber-900">
                    Dibuka oleh <strong>{{ $version->unlocker?->name ?? 'Admin' }}</strong>
                    @if ($version->unlocked_at)
                        pada {{ $version->unlocked_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.
                    @endif
                    @if ($version->unlock_reason)
                        Alasan: &ldquo;{{ $version->unlock_reason }}&rdquo;
                    @endif
                </p>
                <p class="mt-1 text-xs text-amber-800">
                    Riwayat hasil pemeriksaan lama tidak berubah otomatis; aturan yang sudah punya riwayat hanya dapat diedit atau dinonaktifkan. Setelah perbaikan selesai, klik <strong>Kunci Kembali</strong>.
                </p>
            </div>
        @elseif (! $isEditable)
            <div role="status" class="mb-6 rounded-xl border border-slate-200 bg-slate-100 px-4 py-3 text-sm text-slate-800">
                @if ($version->isActive())
                    Versi ini sedang <strong>aktif</strong> dan terkunci sebagai acuan pengajuan laporan baru. Gunakan <strong>Buka Kunci</strong> bila perlu memperbaiki aturan pada versi ini, atau <strong>Salin ke Versi Baru</strong> untuk membuat revisi terpisah.
                @elseif ($version->isArchived())
                    Versi ini sudah <strong>diarsipkan</strong> dan terkunci untuk menjaga konsistensi riwayat pemeriksaan. Gunakan <strong>Buka Kunci</strong> bila ada koreksi yang benar-benar diperlukan, atau <strong>Salin ke Versi Baru</strong> untuk revisi baru.
                @else
                    Versi ini sudah <strong>digunakan oleh pengajuan siswa</strong> dan saat ini terkunci. Gunakan <strong>Buka Kunci</strong> untuk perbaikan terkontrol atau <strong>Salin ke Versi Baru</strong> untuk perubahan berikutnya.
                @endif
            </div>
        @elseif ($enabledRulesCount < 1)
            <div role="status" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Versi draft ini belum memiliki aturan pemeriksaan yang aktif. Tambahkan minimal <strong>1 aturan aktif</strong> agar versi dapat diaktifkan.
            </div>
        @endif

        {{-- Kartu Metadata Versi & Aksi --}}
        <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="metadata-versi-heading">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <h2 id="metadata-versi-heading" class="text-lg font-semibold text-slate-900">
                        {{ $version->title }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Versi <span class="font-mono font-medium text-slate-900">{{ $version->version_number }}</span>
                        &middot; {{ $enabledRulesCount }} aturan aktif dari {{ $totalRulesCount }} total aturan
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a
                        href="{{ route('admin.juknis.document', $version) }}"
                        class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                    >
                        Unduh Dokumen ({{ $docTypeLabel }})
                    </a>

                    @if ($isEditable)
                        <a
                            href="{{ route('admin.juknis.edit', $version) }}"
                            class="inline-flex items-center justify-center rounded-lg border border-teal-300 bg-teal-50 px-3.5 py-2 text-sm font-medium text-teal-800 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        >
                            Edit Versi
                        </a>
                    @endif

                    <button
                        type="button"
                        @click="duplicateModalOpen = true"
                        class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                    >
                        Salin ke Versi Baru
                    </button>

                    @if ($canBeUnlocked)
                        <button
                            type="button"
                            @click="unlockModalOpen = true"
                            class="inline-flex items-center justify-center rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-2 text-sm font-medium text-amber-900 hover:bg-amber-100 focus:outline-none focus:ring-2 focus:ring-amber-500"
                        >
                            Buka Kunci
                        </button>
                    @endif

                    @if ($isUnlocked)
                        <button
                            type="button"
                            @click="lockModalOpen = true"
                            class="inline-flex items-center justify-center rounded-lg bg-slate-800 px-3.5 py-2 text-sm font-semibold text-white hover:bg-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-600"
                        >
                            Kunci Kembali
                        </button>
                    @endif

                    @if ($version->isDraft() && ! $isUsedBySubmissions)
                        <button
                            type="button"
                            @if ($canActivate)
                                @click="activateModalOpen = true"
                            @else
                                disabled
                                title="Tambahkan minimal satu aturan aktif sebelum mengaktifkan versi ini"
                            @endif
                            class="inline-flex items-center justify-center rounded-lg px-3.5 py-2 text-sm font-semibold text-white focus:outline-none focus:ring-2 focus:ring-emerald-600 {{ $canActivate ? 'bg-emerald-700 hover:bg-emerald-800' : 'cursor-not-allowed bg-slate-400' }}"
                        >
                            Aktifkan Versi
                        </button>
                    @endif

                    @if ($isDeletable)
                        <button
                            type="button"
                            @click="deleteVersionModalOpen = true"
                            class="inline-flex items-center justify-center rounded-lg border border-rose-300 bg-rose-50 px-3.5 py-2 text-sm font-medium text-rose-800 hover:bg-rose-100 focus:outline-none focus:ring-2 focus:ring-rose-600"
                        >
                            Hapus Draft
                        </button>
                    @endif
                </div>
            </div>

            <dl class="mt-5 grid grid-cols-1 gap-4 border-t border-slate-100 pt-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Dokumen Sumber</dt>
                    <dd class="mt-1 truncate font-medium text-slate-900" title="{{ $version->source_filename }}">
                        {{ $version->source_filename }}
                    </dd>
                    <dd class="mt-0.5 text-xs text-slate-600">
                        {{ $docTypeLabel }} &middot; {{ $version->formattedFileSize() }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">SHA-256 Dokumen</dt>
                    <dd class="mt-1 flex items-center gap-2">
                        <code class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs text-slate-800" title="{{ $version->sha256 }}">
                            {{ substr($version->sha256, 0, 16) }}&hellip;
                        </code>
                        <button
                            type="button"
                            data-sha="{{ $version->sha256 }}"
                            @click="copySha($el.dataset.sha, 'doc')"
                            class="text-xs font-medium text-teal-700 hover:text-teal-800"
                        >
                            <span x-text="copiedHash ? 'Tersalin' : 'Salin'">Salin</span>
                        </button>
                    </dd>
                </div>

                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Hash Snapshot Aturan</dt>
                    <dd class="mt-1 flex items-center gap-2">
                        <code class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs text-slate-800" title="{{ $ruleSetHash }}">
                            {{ substr($ruleSetHash, 0, 16) }}&hellip;
                        </code>
                        <button
                            type="button"
                            data-sha="{{ $ruleSetHash }}"
                            @click="copySha($el.dataset.sha, 'rule')"
                            class="text-xs font-medium text-teal-700 hover:text-teal-800"
                        >
                            <span x-text="copiedRuleHash ? 'Tersalin' : 'Salin'">Salin</span>
                        </button>
                    </dd>
                </div>

                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Penggunaan Pengajuan</dt>
                    <dd class="mt-1 font-medium text-slate-900">
                        {{ $isUsedBySubmissions ? 'Sudah dipakai pengajuan' : 'Belum dipakai pengajuan' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Diunggah Oleh</dt>
                    <dd class="mt-1 font-medium text-slate-900">{{ $version->uploader?->name ?? 'Admin' }}</dd>
                    <dd class="mt-0.5 text-xs text-slate-600">
                        {{ $version->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }} WIB
                    </dd>
                </div>

                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Diaktifkan / Diperbarui</dt>
                    <dd class="mt-1 font-medium text-slate-900">
                        @if ($version->published_at)
                            {{ $version->published_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                        @else
                            Belum diaktifkan
                        @endif
                    </dd>
                    <dd class="mt-0.5 text-xs text-slate-600">
                        Diperbarui {{ $version->updated_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }} WIB
                    </dd>
                </div>
            </dl>

            @if ($version->notes)
                <div class="mt-5 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Catatan Versi</p>
                    <p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ $version->notes }}</p>
                </div>
            @endif
        </section>

        {{-- Ringkasan Kategori Aturan --}}
        <div class="mb-4 flex flex-wrap gap-2">
            @foreach ($categories as $category)
                @php
                    $count = $categoryCounts[$category->value] ?? 0;
                    $isActiveCat = $categoryFilter === $category->value;
                    $catParams = array_filter([
                        'juknisVersion' => $version,
                        'category' => $isActiveCat ? '' : $category->value,
                        'enabled' => $enabledFilter,
                    ], static fn ($v) => $v !== '');
                @endphp
                <a
                    href="{{ route('admin.juknis.show', $catParams) }}"
                    class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition {{ $isActiveCat ? 'border-teal-600 bg-teal-700 text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-teal-300 hover:bg-teal-50 hover:text-teal-800' }}"
                >
                    <span>{{ $category->label() }}</span>
                    <span class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $isActiveCat ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700' }}">
                        {{ $count }}
                    </span>
                </a>
            @endforeach
        </div>

        {{-- Bagian Daftar Aturan --}}
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-labelledby="daftar-aturan-heading">
            <div class="flex flex-col gap-3 border-b border-slate-200 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h3 id="daftar-aturan-heading" class="text-base font-semibold text-slate-900">
                        Daftar Aturan Pemeriksaan
                    </h3>
                    <p class="mt-0.5 text-xs text-slate-600">
                        Menampilkan {{ $rules->count() }} dari {{ $totalRulesCount }} aturan pada versi ini.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <form method="GET" action="{{ route('admin.juknis.show', $version) }}" class="flex flex-wrap items-center gap-2">
                        <label for="filter-category" class="sr-only">Filter kategori</label>
                        <select
                            id="filter-category"
                            name="category"
                            class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        >
                            <option value="">Semua kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->value }}" @selected($categoryFilter === $category->value)>
                                    {{ $category->label() }}
                                </option>
                            @endforeach
                        </select>

                        <label for="filter-enabled" class="sr-only">Filter status aktif</label>
                        <select
                            id="filter-enabled"
                            name="enabled"
                            class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        >
                            <option value="">Semua status</option>
                            <option value="1" @selected($enabledFilter === '1')>Aktif</option>
                            <option value="0" @selected($enabledFilter === '0')>Nonaktif</option>
                        </select>

                        <button
                            type="submit"
                            class="rounded-lg border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100"
                        >
                            Filter
                        </button>

                        @if ($categoryFilter !== '' || $enabledFilter !== '')
                            <a
                                href="{{ route('admin.juknis.show', $version) }}"
                                class="rounded-lg px-2 py-1.5 text-xs font-medium text-teal-700 hover:text-teal-800"
                            >
                                Reset
                            </a>
                        @endif
                    </form>

                    @if ($isEditable)
                        <a
                            href="{{ route('admin.juknis.rules.create', $version) }}"
                            class="inline-flex items-center justify-center rounded-lg bg-teal-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        >
                            + Tambah Aturan
                        </a>
                    @endif
                </div>
            </div>

            @if ($rules->isEmpty())
                <div class="px-5 py-12 text-center">
                    @if ($totalRulesCount === 0)
                        <p class="text-sm font-medium text-slate-900">Belum ada aturan pemeriksaan pada versi ini.</p>
                        <p class="mt-1 text-sm text-slate-600">
                            Tambahkan aturan terstruktur (format, struktur, isi, bahasa, referensi, heuristik AI, atau verifikasi manual).
                        </p>
                        @if ($isEditable)
                            <a
                                href="{{ route('admin.juknis.rules.create', $version) }}"
                                class="mt-4 inline-flex items-center justify-center rounded-lg bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800"
                            >
                                Tambah Aturan Pertama
                            </a>
                        @endif
                    @else
                        <p class="text-sm font-medium text-slate-900">Tidak ada aturan yang sesuai filter.</p>
                        <a
                            href="{{ route('admin.juknis.show', $version) }}"
                            class="mt-3 inline-flex items-center text-sm font-medium text-teal-700 hover:text-teal-800"
                        >
                            Reset filter
                        </a>
                    @endif
                </div>
            @else
                {{-- Tabel Desktop --}}
                <div class="hidden overflow-x-auto lg:block">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-5 py-3">Kode</th>
                                <th scope="col" class="px-4 py-3">Aturan</th>
                                <th scope="col" class="px-4 py-3">Kategori &amp; Metode</th>
                                <th scope="col" class="px-4 py-3">Prioritas</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white align-top">
                            @foreach ($rules as $rule)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-4 whitespace-nowrap">
                                        <code class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-900">
                                            {{ $rule->rule_code }}
                                        </code>
                                        <p class="mt-1 text-xs text-slate-500">Urutan: {{ $rule->sort_order }}</p>
                                    </td>
                                    <td class="max-w-xl px-4 py-4">
                                        <p class="font-semibold text-slate-900">{{ $rule->title }}</p>
                                        @if ($rule->target_section)
                                            <p class="mt-0.5 text-xs font-medium text-teal-700">
                                                Target: {{ $rule->target_section }}
                                            </p>
                                        @endif
                                        <p class="mt-1 text-xs leading-relaxed text-slate-700">{{ $rule->rule_definition }}</p>

                                        @if ($rule->parameters !== null)
                                            <details class="mt-2">
                                                <summary class="cursor-pointer text-xs font-medium text-slate-600 hover:text-slate-900">
                                                    Lihat parameter JSON
                                                </summary>
                                                <pre class="mt-1.5 overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-xs text-slate-100">{{ json_encode($rule->parameters, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                            </details>
                                        @endif

                                        @if ($rule->failure_message || $rule->suggestion_template)
                                            <details class="mt-1.5">
                                                <summary class="cursor-pointer text-xs font-medium text-slate-600 hover:text-slate-900">
                                                    Lihat pesan &amp; saran
                                                </summary>
                                                <div class="mt-1.5 space-y-1.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">
                                                    @if ($rule->failure_message)
                                                        <p><strong class="text-slate-900">Pesan:</strong> {{ $rule->failure_message }}</p>
                                                    @endif
                                                    @if ($rule->suggestion_template)
                                                        <p><strong class="text-slate-900">Saran:</strong> {{ $rule->suggestion_template }}</p>
                                                    @endif
                                                </div>
                                            </details>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap text-xs">
                                        <p class="font-medium text-slate-800">{{ $rule->category->label() }}</p>
                                        <p class="mt-0.5 text-slate-500">{{ $rule->check_method->label() }}</p>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $rule->severity->badgeClass() }}">
                                            {{ $rule->severity->label() }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        @if ($rule->is_enabled)
                                            <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-900">
                                                Aktif
                                            </span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                                Nonaktif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 text-right whitespace-nowrap">
                                        @if ($isEditable)
                                            @php
                                                $ruleInHistory = (bool) ($rule->has_rule_results || $rule->has_findings);
                                            @endphp
                                            <div class="inline-flex items-center gap-2">
                                                <a
                                                    href="{{ route('admin.juknis.rules.edit', [$version, $rule]) }}"
                                                    class="rounded-lg border border-teal-300 bg-teal-50 px-2.5 py-1.5 text-xs font-medium text-teal-800 hover:bg-teal-100"
                                                >
                                                    Edit
                                                </a>
                                                @if ($ruleInHistory)
                                                    <span
                                                        class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs text-slate-500"
                                                        title="Aturan sudah memiliki riwayat hasil pemeriksaan atau temuan sehingga tidak dapat dihapus. Edit atau nonaktifkan aturan ini saja."
                                                    >
                                                        Ada riwayat
                                                    </span>
                                                @else
                                                    <button
                                                        type="button"
                                                        data-action="{{ route('admin.juknis.rules.destroy', [$version, $rule]) }}"
                                                        data-code="{{ $rule->rule_code }}"
                                                        @click="openDeleteRule($el.dataset.action, $el.dataset.code)"
                                                        class="rounded-lg border border-rose-300 bg-rose-50 px-2.5 py-1.5 text-xs font-medium text-rose-800 hover:bg-rose-100"
                                                    >
                                                        Hapus
                                                    </button>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-xs text-slate-400">Terkunci</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Kartu Mobile & Tablet --}}
                <ul class="divide-y divide-slate-200 lg:hidden">
                    @foreach ($rules as $rule)
                        <li class="p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <code class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-900">
                                        {{ $rule->rule_code }}
                                    </code>
                                    <span class="text-xs text-slate-500">#{{ $rule->sort_order }}</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $rule->severity->badgeClass() }}">
                                        {{ $rule->severity->label() }}
                                    </span>
                                    @if ($rule->is_enabled)
                                        <span class="inline-flex items-center rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-900">
                                            Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-200 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                                            Nonaktif
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <p class="mt-2 text-sm font-semibold text-slate-900">{{ $rule->title }}</p>
                            <p class="mt-0.5 text-xs text-slate-600">
                                {{ $rule->category->label() }} &middot; {{ $rule->check_method->label() }}
                                @if ($rule->target_section)
                                    &middot; <span class="font-medium text-teal-700">{{ $rule->target_section }}</span>
                                @endif
                            </p>
                            <p class="mt-1.5 text-xs leading-relaxed text-slate-700">{{ $rule->rule_definition }}</p>

                            @if ($rule->parameters !== null)
                                <details class="mt-2">
                                    <summary class="cursor-pointer text-xs font-medium text-slate-600">Parameter JSON</summary>
                                    <pre class="mt-1.5 overflow-x-auto rounded-lg bg-slate-900 p-2.5 font-mono text-[11px] text-slate-100">{{ json_encode($rule->parameters, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                </details>
                            @endif

                            @if ($rule->failure_message || $rule->suggestion_template)
                                <details class="mt-1.5">
                                    <summary class="cursor-pointer text-xs font-medium text-slate-600">Pesan &amp; saran</summary>
                                    <div class="mt-1.5 space-y-1 rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-xs text-slate-700">
                                        @if ($rule->failure_message)
                                            <p><strong class="text-slate-900">Pesan:</strong> {{ $rule->failure_message }}</p>
                                        @endif
                                        @if ($rule->suggestion_template)
                                            <p><strong class="text-slate-900">Saran:</strong> {{ $rule->suggestion_template }}</p>
                                        @endif
                                    </div>
                                </details>
                            @endif

                            @if ($isEditable)
                                @php
                                    $ruleInHistory = (bool) ($rule->has_rule_results || $rule->has_findings);
                                @endphp
                                <div class="mt-3 flex gap-2">
                                    <a
                                        href="{{ route('admin.juknis.rules.edit', [$version, $rule]) }}"
                                        class="flex-1 rounded-lg border border-teal-300 bg-teal-50 px-3 py-2 text-center text-xs font-medium text-teal-800 hover:bg-teal-100"
                                    >
                                        Edit Aturan
                                    </a>
                                    @if ($ruleInHistory)
                                        <span
                                            class="inline-flex items-center rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-500"
                                            title="Aturan sudah memiliki riwayat hasil pemeriksaan atau temuan sehingga tidak dapat dihapus."
                                        >
                                            Ada riwayat
                                        </span>
                                    @else
                                        <button
                                            type="button"
                                            data-action="{{ route('admin.juknis.rules.destroy', [$version, $rule]) }}"
                                            data-code="{{ $rule->rule_code }}"
                                            @click="openDeleteRule($el.dataset.action, $el.dataset.code)"
                                            class="rounded-lg border border-rose-300 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800 hover:bg-rose-100"
                                        >
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Modal Konfirmasi Aktivasi Versi --}}
        @if ($canActivate)
            <div
                x-show="activateModalOpen"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="activate-modal-title"
                @click.self="activateModalOpen = false"
            >
                <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                    <h3 id="activate-modal-title" class="text-base font-semibold text-slate-900">
                        Aktifkan Versi {{ $version->version_number }}?
                    </h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                        Setelah diaktifkan, versi ini berisi <strong>{{ $enabledRulesCount }} aturan aktif</strong> dan akan <strong>dikunci</strong> sebagai acuan pengajuan baru. Jika suatu saat diperlukan perbaikan, admin dapat membuka kuncinya sementara dengan mencatat alasan. Versi aktif sebelumnya, jika ada, otomatis diubah menjadi <strong>Arsip</strong>.
                    </p>
                    <p class="mt-2 text-xs text-slate-500">
                        Pengajuan lama tetap memakai versi juknis yang terkunci saat pengajuan pertama dibuat.
                    </p>
                    <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="activateModalOpen = false"
                        >
                            Batal
                        </button>
                        <form
                            method="POST"
                            action="{{ route('admin.juknis.activate', $version) }}"
                            @submit="if (isSubmittingAction) { $event.preventDefault(); return; } isSubmittingAction = true;"
                        >
                            @csrf
                            <button
                                type="submit"
                                :disabled="isSubmittingAction"
                                class="w-full rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-70 sm:w-auto"
                            >
                                <span x-text="isSubmittingAction ? 'Mengaktifkan...' : 'Ya, Aktifkan Versi'">Ya, Aktifkan Versi</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        {{-- Modal Salin ke Versi Draft Baru --}}
        <div
            x-show="duplicateModalOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="duplicate-modal-title"
            @click.self="duplicateModalOpen = false"
        >
            <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl">
                <h3 id="duplicate-modal-title" class="text-base font-semibold text-slate-900">
                    Salin Versi {{ $version->version_number }} ke Draft Baru
                </h3>
                <p class="mt-1.5 text-sm text-slate-600">
                    Dokumen pedoman dan seluruh {{ $totalRulesCount }} aturan akan disalin ke versi draft baru yang dapat diedit bebas.
                </p>

                <form
                    method="POST"
                    action="{{ route('admin.juknis.duplicate', $version) }}"
                    class="mt-5 space-y-4"
                    @submit="if (isSubmittingAction) { $event.preventDefault(); return; } isSubmittingAction = true;"
                >
                    @csrf

                    <div>
                        <label for="dup_version_number" class="block text-sm font-medium text-slate-800">
                            Nomor Versi Baru <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="dup_version_number"
                            name="version_number"
                            type="text"
                            required
                            maxlength="30"
                            value="{{ old('version_number') }}"
                            placeholder="Contoh: 2026.2"
                            class="mt-1.5 block w-full rounded-lg border px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600 {{ $errors->has('version_number') ? 'border-rose-400 bg-rose-50' : 'border-slate-300' }}"
                        >
                        @error('version_number')
                            <p class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="dup_title" class="block text-sm font-medium text-slate-800">
                            Judul Pedoman <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="dup_title"
                            name="title"
                            type="text"
                            required
                            maxlength="200"
                            value="{{ old('title', $version->title) }}"
                            class="mt-1.5 block w-full rounded-lg border px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600 {{ $errors->has('title') ? 'border-rose-400 bg-rose-50' : 'border-slate-300' }}"
                        >
                        @error('title')
                            <p class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="dup_notes" class="block text-sm font-medium text-slate-800">
                            Catatan Revisi (opsional)
                        </label>
                        <textarea
                            id="dup_notes"
                            name="notes"
                            rows="3"
                            maxlength="5000"
                            placeholder="Ringkas alasan pembuatan versi baru ini..."
                            class="mt-1.5 block w-full rounded-lg border px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600 {{ $errors->has('notes') ? 'border-rose-400 bg-rose-50' : 'border-slate-300' }}"
                        >{{ old('notes') }}</textarea>
                        @error('notes')
                            <p class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="duplicateModalOpen = false"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmittingAction"
                            class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-70"
                        >
                            <span x-text="isSubmittingAction ? 'Menyalin...' : 'Buat Salinan Draft'">Buat Salinan Draft</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Konfirmasi Hapus Versi Draft --}}
        @if ($isDeletable)
            <div
                x-show="deleteVersionModalOpen"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="delete-version-modal-title"
                @click.self="deleteVersionModalOpen = false"
            >
                <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                    <h3 id="delete-version-modal-title" class="text-base font-semibold text-slate-900">
                        Hapus Draft v{{ $version->version_number }}?
                    </h3>
                    <p class="mt-2 text-sm text-slate-600">
                        Dokumen pedoman sumber dan {{ $totalRulesCount }} aturan di dalam draft ini akan dihapus permanen. Tindakan ini tidak dapat dibatalkan.
                    </p>
                    <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="deleteVersionModalOpen = false"
                        >
                            Batal
                        </button>
                        <form
                            method="POST"
                            action="{{ route('admin.juknis.destroy', $version) }}"
                            @submit="if (isSubmittingAction) { $event.preventDefault(); return; } isSubmittingAction = true;"
                        >
                            @csrf
                            @method('DELETE')
                            <button
                                type="submit"
                                :disabled="isSubmittingAction"
                                class="w-full rounded-lg bg-rose-700 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-800 disabled:opacity-70 sm:w-auto"
                            >
                                <span x-text="isSubmittingAction ? 'Menghapus...' : 'Ya, Hapus Draft'">Ya, Hapus Draft</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        {{-- Modal Konfirmasi Hapus Aturan --}}
        @if ($isEditable)
            <div
                x-show="deleteRuleModalOpen"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="delete-rule-modal-title"
                @click.self="deleteRuleModalOpen = false"
            >
                <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                    <h3 id="delete-rule-modal-title" class="text-base font-semibold text-slate-900">
                        Hapus Aturan <span class="font-mono" x-text="deleteRuleCode"></span>?
                    </h3>
                    <p class="mt-2 text-sm text-slate-600">
                        Aturan ini akan dihapus permanen dari versi v{{ $version->version_number }}.
                    </p>
                    <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="deleteRuleModalOpen = false"
                        >
                            Batal
                        </button>
                        <form
                            method="POST"
                            :action="deleteRuleAction"
                            @submit="if (isSubmittingAction) { $event.preventDefault(); return; } isSubmittingAction = true;"
                        >
                            @csrf
                            @method('DELETE')
                            <button
                                type="submit"
                                :disabled="isSubmittingAction"
                                class="w-full rounded-lg bg-rose-700 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-800 disabled:opacity-70 sm:w-auto"
                            >
                                <span x-text="isSubmittingAction ? 'Menghapus...' : 'Ya, Hapus Aturan'">Ya, Hapus Aturan</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        {{-- Modal Konfirmasi Buka Kunci Versi --}}
        @if ($canBeUnlocked)
            <div
                x-show="unlockModalOpen"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="unlock-modal-title"
                @click.self="unlockModalOpen = false"
            >
                <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                    <h3 id="unlock-modal-title" class="text-base font-semibold text-slate-900">
                        Buka Kunci Versi {{ $version->version_number }}?
                    </h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                        Membuka kunci mengizinkan pengeditan metadata, dokumen, dan aturan pada versi ini. Tindakan ini dicatat di log keamanan, dan riwayat pemeriksaan lama tetap menyimpan hasil sebelumnya.
                    </p>
                    <form
                        method="POST"
                        action="{{ route('admin.juknis.unlock', $version) }}"
                        class="mt-4 space-y-4"
                        @submit="if (isSubmittingAction) { $event.preventDefault(); return; } isSubmittingAction = true;"
                    >
                        @csrf
                        <div>
                            <label for="unlock_reason" class="block text-sm font-medium text-slate-800">
                                Alasan membuka kunci <span class="text-rose-600">*</span>
                            </label>
                            <textarea
                                id="unlock_reason"
                                name="unlock_reason"
                                rows="3"
                                required
                                minlength="5"
                                maxlength="500"
                                placeholder="Contoh: Koreksi ejaan nama font FMT-002 menjadi Times New Roman."
                                class="mt-1.5 block w-full rounded-lg border px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500 {{ $errors->has('unlock_reason') ? 'border-rose-400 bg-rose-50' : 'border-slate-300' }}"
                            >{{ old('unlock_reason') }}</textarea>
                            @error('unlock_reason')
                                <p class="mt-1.5 text-xs font-medium text-rose-700">{{ $message }}</p>
                            @else
                                <p class="mt-1 text-xs text-slate-500">Minimal 5 karakter, maksimal 500 karakter.</p>
                            @enderror
                        </div>
                        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="unlockModalOpen = false"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="isSubmittingAction"
                                class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700 disabled:opacity-70"
                            >
                                <span x-text="isSubmittingAction ? 'Membuka...' : 'Ya, Buka Kunci'">Ya, Buka Kunci</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        {{-- Modal Konfirmasi Kunci Kembali Versi --}}
        @if ($isUnlocked)
            <div
                x-show="lockModalOpen"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="lock-modal-title"
                @click.self="lockModalOpen = false"
            >
                <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                    <h3 id="lock-modal-title" class="text-base font-semibold text-slate-900">
                        Kunci Kembali Versi {{ $version->version_number }}?
                    </h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                        Setelah dikunci kembali, metadata, dokumen, dan aturan versi ini tidak dapat diubah sampai kunci dibuka lagi.
                    </p>
                    <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="lockModalOpen = false"
                        >
                            Batal
                        </button>
                        <form
                            method="POST"
                            action="{{ route('admin.juknis.lock', $version) }}"
                            @submit="if (isSubmittingAction) { $event.preventDefault(); return; } isSubmittingAction = true;"
                        >
                            @csrf
                            <button
                                type="submit"
                                :disabled="isSubmittingAction"
                                class="w-full rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-900 disabled:opacity-70 sm:w-auto"
                            >
                                <span x-text="isSubmittingAction ? 'Mengunci...' : 'Ya, Kunci Kembali'">Ya, Kunci Kembali</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-layouts.admin>