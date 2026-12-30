<x-layouts.admin
    :title="'Detail ' . $submission->reference_number"
    subtitle="Identitas siswa, riwayat versi, hasil pemeriksaan, indikasi AI, komentar pembimbing, dan dokumen PDF"
>
    @php
        $latestVersion = $versions->first();
        $latestVersionId = $latestVersion?->id;

        $initialTab = 'ringkasan';
        if ($errors->hasAny(['comment_type', 'finding_id', 'comment_text', 'include_in_pdf'])) {
            $initialTab = 'komentar';
        } elseif ($errors->hasAny(['finding_ids', 'comment_ids'])) {
            $initialTab = 'dokumen';
        }

        $oldVersionId = old('submitted_version_id');
        $initialVersionId = (is_numeric($oldVersionId) && $versions->contains('id', (int) $oldVersionId))
            ? (int) $oldVersionId
            : $latestVersionId;

        $initialDeleteModalOpen = $errors->has('confirm_reference');

        $latestRun = $latestVersion?->inspectionRuns->first();
        $latestFindings = $latestRun?->findings ?? collect();
        $latestRegularFindings = $latestFindings->reject(static fn ($f): bool => (bool) $f->is_ai_indicator)->values();
        $latestAiFindings = $latestFindings->filter(static fn ($f): bool => (bool) $f->is_ai_indicator)->values();
        $latestSummaryCounts = [
            'red' => $latestRegularFindings->filter(static fn ($f): bool => $f->highlightTone() === 'red')->count(),
            'yellow' => $latestRegularFindings->filter(static fn ($f): bool => $f->highlightTone() === 'yellow')->count(),
            'neutral' => $latestRegularFindings->filter(static fn ($f): bool => $f->highlightTone() === 'neutral')->count(),
            'ai' => $latestAiFindings->count(),
            'pdf' => $latestRun?->pdfReports->count() ?? 0,
            'comments' => $latestVersion?->adminComments->count() ?? 0,
        ];

        $totalPdfCount = $versions->sum(static fn ($v): int => $v->inspectionRuns->sum(static fn ($r): int => $r->pdfReports->count()));
        $totalCommentCount = $versions->sum(static fn ($v): int => $v->adminComments->count());
        $totalRegularLatest = $latestRegularFindings->count();
        $totalAiLatest = $latestAiFindings->count();

        $oldRunId = old('submitted_run_id');
    @endphp

    <div
        x-data="{
            activeTab: @js($initialTab),
            selectedVersionId: @js($initialVersionId),
            findingCategoryFilter: 'all',
            approveModalOpen: false,
        reopenModalOpen: false,
        regenerateLinkModalOpen: false,
        deleteModalOpen: @js($initialDeleteModalOpen),
    }"
    @keydown.escape.window="approveModalOpen = false; reopenModalOpen = false; regenerateLinkModalOpen = false; deleteModalOpen = false"
    >
        {{-- Navigasi kembali & header ringkas --}}
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-wrap items-center gap-3">
                <a
                    href="{{ route('admin.submissions.index') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                    <span>Kembali</span>
                </a>
                <span class="font-mono text-sm font-semibold text-teal-800">{{ $submission->reference_number }}</span>
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $submission->status->badgeClass() }}">
                    {{ $submission->status->label() }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700 ring-1 ring-inset ring-slate-300">
                    {{ $versions->count() }} versi tersimpan
                </span>
                @if ($latestVersion)
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-medium ring-1 ring-inset {{ $latestVersion->processing_status->badgeClass() }}">
                        {{ $latestVersion->versionLabel() }}: {{ $latestVersion->processing_status->label() }}
                    </span>
                @endif
            </div>
        </div>

        @if ($submission->isDeleting())
            <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900" role="alert">
                Pengajuan ini berstatus <strong>Sedang Dihapus</strong>. Akses portal siswa, pemeriksaan otomatis, komentar baru, pembuatan PDF, serta aksi persetujuan telah dinonaktifkan. Anda dapat mencoba ulang pembersihan file privat melalui tombol <strong>Hapus Pengajuan</strong> di kolom samping.
            </div>
        @endif

        @if (is_array(session('issued_access_link')) && (int) (session('issued_access_link')['submission_id'] ?? 0) === (int) $submission->getKey())
            @include('admin.access-links.partials.issued-banner', ['issued' => session('issued_access_link')])
        @endif

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            {{-- Kolom utama --}}
            <div class="space-y-5 xl:col-span-2">
                {{-- Navigasi 6 tab detail pengajuan --}}
                <nav
                    class="flex gap-1.5 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1.5"
                    aria-label="Bagian detail pengajuan"
                    role="tablist"
                >
                    @php
                        $tabs = [
                            ['id' => 'ringkasan', 'label' => 'Ringkasan', 'count' => null],
                            ['id' => 'versi', 'label' => 'Riwayat Versi', 'count' => $versions->count()],
                            ['id' => 'temuan', 'label' => 'Hasil Pemeriksaan', 'count' => $totalRegularLatest],
                            ['id' => 'ai', 'label' => 'Indikasi AI', 'count' => $totalAiLatest],
                            ['id' => 'komentar', 'label' => 'Komentar Pembimbing', 'count' => $totalCommentCount],
                            ['id' => 'dokumen', 'label' => 'Dokumen', 'count' => $totalPdfCount + $versions->count()],
                        ];
                    @endphp
                    @foreach ($tabs as $tab)
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === @js($tab['id']) ? 'true' : 'false'"
                            @click="activeTab = @js($tab['id'])"
                            :class="activeTab === @js($tab['id'])
                                ? 'bg-teal-700 text-white shadow-sm'
                                : 'text-slate-700 hover:bg-slate-100'"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold transition focus:outline-none focus:ring-2 focus:ring-teal-600 sm:text-sm"
                        >
                            <span>{{ $tab['label'] }}</span>
                            @if ($tab['count'] !== null)
                                <span
                                    :class="activeTab === @js($tab['id'])
                                        ? 'bg-white/20 text-white'
                                        : 'bg-slate-100 text-slate-600'"
                                    class="rounded-full px-1.5 py-0.5 text-[11px] font-medium leading-none"
                                >
                                    {{ $tab['count'] }}
                                </span>
                            @endif
                        </button>
                    @endforeach
                </nav>

                {{-- TAB 1: RINGKASAN --}}
                <div x-show="activeTab === 'ringkasan'" class="space-y-5" role="tabpanel">
                    <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="identitas-heading">
                        <h2 id="identitas-heading" class="text-base font-semibold text-slate-900">
                            Identitas Pengajuan
                        </h2>

                        <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Nama Lengkap Siswa</dt>
                                <dd class="mt-1 font-medium text-slate-900">{{ $submission->student_name }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Kelas</dt>
                                <dd class="mt-1 font-medium text-slate-900">{{ $submission->class_name }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">NIS</dt>
                                <dd class="mt-1 font-mono text-slate-900">{{ $submission->nis }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Nomor WhatsApp</dt>
                                <dd class="mt-1 font-mono text-slate-900">{{ $submission->whatsapp }}</dd>
                                <p class="mt-0.5 text-xs text-slate-500">Untuk kontak manual pembimbing (tidak ada pengiriman otomatis).</p>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Tempat / Instansi PKL</dt>
                                <dd class="mt-1 text-slate-900">{{ $submission->internship_place }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Pengajuan Pertama</dt>
                                <dd class="mt-1 text-slate-700">{{ $submission->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Pembaruan Terakhir</dt>
                                <dd class="mt-1 text-slate-700">{{ $submission->updated_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB</dd>
                            </div>

                            @if ($submission->approved_at)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Disetujui Pada</dt>
                                    <dd class="mt-1 text-emerald-800">
                                        {{ $submission->approved_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                        @if ($submission->approvedBy)
                                            <span class="block text-xs text-slate-600">oleh {{ $submission->approvedBy->name }}</span>
                                        @endif
                                    </dd>
                                </div>
                            @endif

                            @if ($submission->reopened_at)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Terakhir Dibuka Kembali</dt>
                                    <dd class="mt-1 text-amber-800">
                                        {{ $submission->reopened_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                    </dd>
                                </div>
                            @endif
                        </dl>
                    </section>

                    <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="ringkasan-hasil-heading">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 id="ringkasan-hasil-heading" class="text-base font-semibold text-slate-900">
                                    Ringkasan Pemeriksaan Versi Terbaru
                                </h2>
                                <p class="mt-0.5 text-xs text-slate-600">
                                    @if ($latestVersion && $latestRun)
                                        {{ $latestVersion->versionLabel() }} &middot; {{ $latestRun->runLabel() }} &middot;
                                        Status: {{ $latestRun->status->label() }}
                                    @elseif ($latestVersion)
                                        {{ $latestVersion->versionLabel() }} belum memiliki proses pemeriksaan tercatat.
                                    @else
                                        Belum ada versi dokumen yang diunggah.
                                    @endif
                                </p>
                            </div>

                            @if ($latestVersion && $latestRun)
                                <span class="inline-flex w-fit items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $latestRun->status->badgeClass() }}">
                                    {{ $latestRun->status->label() }}
                                </span>
                            @endif
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div class="rounded-lg border border-rose-200 bg-rose-50/70 p-3">
                                <p class="text-[11px] font-medium uppercase tracking-wide text-rose-800">Wajib (Merah)</p>
                                <p class="mt-1 text-2xl font-bold text-rose-900">{{ $latestSummaryCounts['red'] }}</p>
                                <p class="text-[11px] text-rose-700">Kritis &amp; Tinggi</p>
                            </div>
                            <div class="rounded-lg border border-amber-200 bg-amber-50/70 p-3">
                                <p class="text-[11px] font-medium uppercase tracking-wide text-amber-800">Perhatikan (Kuning)</p>
                                <p class="mt-1 text-2xl font-bold text-amber-900">{{ $latestSummaryCounts['yellow'] }}</p>
                                <p class="text-[11px] text-amber-700">Sedang &amp; Rendah</p>
                            </div>
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                                <p class="text-[11px] font-medium uppercase tracking-wide text-slate-600">Informasi</p>
                                <p class="mt-1 text-2xl font-bold text-slate-900">{{ $latestSummaryCounts['neutral'] }}</p>
                                <p class="text-[11px] text-slate-500">Verifikasi / Info</p>
                            </div>
                            <div class="rounded-lg border border-slate-300 bg-white p-3">
                                <p class="text-[11px] font-medium uppercase tracking-wide text-slate-600">Indikasi AI*</p>
                                <p class="mt-1 text-2xl font-bold text-slate-800">{{ $latestSummaryCounts['ai'] }}</p>
                                <p class="text-[11px] text-slate-500">Dipisahkan (Heuristik)</p>
                            </div>
                        </div>

                        <p class="mt-3 text-xs text-slate-500">
                            *Catatan indikasi AI dipisahkan dari temuan terkonfirmasi dan ikut disertakan pada PDF otomatis awal dengan penanda kuning warning untuk verifikasi pembimbing.
                        </p>

                        <div class="mt-4 flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="activeTab = 'temuan'"
                                class="inline-flex items-center rounded-lg bg-teal-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                            >
                                Lihat Hasil Pemeriksaan
                            </button>
                            <button
                                type="button"
                                @click="activeTab = 'ai'"
                                class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                            >
                                Tinjau Indikasi AI ({{ $latestSummaryCounts['ai'] }})
                            </button>
                            <button
                                type="button"
                                @click="activeTab = 'dokumen'"
                                class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                            >
                                Dokumen &amp; PDF ({{ $latestSummaryCounts['pdf'] }})
                            </button>
                        </div>
                    </section>
                </div>

                {{-- TAB 2: RIWAYAT VERSI --}}
                <div x-show="activeTab === 'versi'" x-cloak role="tabpanel">
                    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-labelledby="versi-heading">
                        <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
                            <h2 id="versi-heading" class="text-base font-semibold text-slate-900">
                                Riwayat Versi Laporan (.docx)
                            </h2>
                            <p class="mt-1 text-xs text-slate-600">
                                Dokumen asli disimpan utuh secara privat. Setiap revisi siswa menambah versi baru (V1, V2, dst.) tanpa menimpa versi sebelumnya.
                            </p>
                        </div>

                        @if ($versions->isEmpty())
                            <p class="px-6 py-8 text-center text-sm text-slate-500">
                                Belum ada versi dokumen yang tersimpan.
                            </p>
                        @else
                            {{-- Tampilan kartu mobile --}}
                            <ul class="divide-y divide-slate-200 md:hidden">
                                @foreach ($versions as $version)
                                    @php
                                        $vRun = $version->inspectionRuns->first();
                                        $vRegCount = $vRun ? $vRun->findings->reject(static fn ($f): bool => (bool) $f->is_ai_indicator)->count() : 0;
                                        $vPdfCount = $vRun ? $vRun->pdfReports->count() : 0;
                                    @endphp
                                    <li class="p-4">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-2">
                                                <span class="rounded bg-slate-900 px-2 py-0.5 text-xs font-semibold text-white">
                                                    {{ $version->versionLabel() }}
                                                </span>
                                                @if ($loop->first)
                                                    <span class="rounded-full bg-teal-100 px-2 py-0.5 text-[11px] font-medium text-teal-900">
                                                        Terbaru
                                                    </span>
                                                @endif
                                            </div>
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $version->processing_status->badgeClass() }}">
                                                {{ $version->processing_status->label() }}
                                            </span>
                                        </div>
                                        <p class="mt-2 break-all text-sm font-medium text-slate-900">{{ $version->source_filename }}</p>
                                        <p class="mt-1 text-xs text-slate-600">
                                            {{ $version->formattedFileSize() }} &middot;
                                            {{ $version->uploaded_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB
                                        </p>
                                        <p class="mt-1 text-xs text-slate-600">
                                            {{ $vRun ? $vRun->runLabel() : 'Belum ada run' }} &middot;
                                            {{ $vRegCount }} temuan terkonfirmasi &middot;
                                            {{ $vPdfCount }} PDF
                                        </p>
                                        <p class="mt-1 font-mono text-[11px] text-slate-500" title="{{ $version->sha256 }}">
                                            SHA-256: {{ substr($version->sha256, 0, 16) }}&hellip;
                                        </p>
                                        <div class="mt-3 flex flex-col gap-2">
                                            <a
                                                href="{{ route('admin.submissions.versions.download', [$submission, $version]) }}"
                                                class="inline-flex w-full items-center justify-center rounded-lg border border-teal-300 bg-teal-50 px-3 py-2 text-sm font-medium text-teal-900 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                            >
                                                Unduh {{ $version->versionLabel() }} (.docx)
                                            </a>
                                            <button
                                                type="button"
                                                @click="selectedVersionId = {{ (int) $version->id }}; activeTab = 'temuan'"
                                                class="inline-flex w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                            >
                                                Lihat Hasil Pemeriksaan {{ $version->versionLabel() }}
                                            </button>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>

                            {{-- Tampilan tabel desktop --}}
                            <div class="hidden overflow-x-auto md:block">
                                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                                        <tr>
                                            <th scope="col" class="px-5 py-3">Versi</th>
                                            <th scope="col" class="px-4 py-3">File &amp; Checksum</th>
                                            <th scope="col" class="px-4 py-3">Pemeriksaan</th>
                                            <th scope="col" class="px-4 py-3">Status Proses</th>
                                            <th scope="col" class="px-4 py-3">Waktu Unggah</th>
                                            <th scope="col" class="px-5 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($versions as $version)
                                            @php
                                                $vRun = $version->inspectionRuns->first();
                                                $vRegCount = $vRun ? $vRun->findings->reject(static fn ($f): bool => (bool) $f->is_ai_indicator)->count() : 0;
                                                $vPdfCount = $vRun ? $vRun->pdfReports->count() : 0;
                                            @endphp
                                            <tr class="hover:bg-slate-50/80">
                                                <td class="whitespace-nowrap px-5 py-3.5">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="rounded bg-slate-900 px-2 py-0.5 text-xs font-semibold text-white">
                                                            {{ $version->versionLabel() }}
                                                        </span>
                                                        @if ($loop->first)
                                                            <span class="rounded-full bg-teal-100 px-2 py-0.5 text-[11px] font-medium text-teal-900">
                                                                Terbaru
                                                            </span>
                                                        @endif
                                                    </div>
                                                </td>
                                                <td class="px-4 py-3.5">
                                                    <p class="break-all font-medium text-slate-900">{{ $version->source_filename }}</p>
                                                    <p class="mt-0.5 text-[11px] text-slate-500">
                                                        {{ $version->formattedFileSize() }} &middot;
                                                        <span class="font-mono" title="{{ $version->sha256 }}">SHA-256: {{ substr($version->sha256, 0, 12) }}&hellip;</span>
                                                    </p>
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-700">
                                                    @if ($vRun)
                                                        <p class="font-medium text-slate-900">{{ $vRun->runLabel() }} &middot; {{ $vRegCount }} temuan</p>
                                                        <p class="text-slate-500">{{ $vPdfCount }} dokumen PDF</p>
                                                    @else
                                                        <span class="text-slate-500">Belum berjalan</span>
                                                    @endif
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3.5">
                                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $version->processing_status->badgeClass() }}">
                                                        {{ $version->processing_status->label() }}
                                                    </span>
                                                </td>
                                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-600">
                                                    {{ $version->uploaded_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB
                                                </td>
                                                <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <button
                                                            type="button"
                                                            @click="selectedVersionId = {{ (int) $version->id }}; activeTab = 'temuan'"
                                                            class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                                        >
                                                            Temuan
                                                        </button>
                                                        <a
                                                            href="{{ route('admin.submissions.versions.download', [$submission, $version]) }}"
                                                            class="inline-flex items-center rounded-lg border border-teal-300 bg-teal-50 px-3 py-1.5 text-xs font-medium text-teal-900 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                                        >
                                                            Unduh DOCX
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>
                </div>

                {{-- TAB 3: HASIL PEMERIKSAAN (TEMUAN TERKONFIRMASI) --}}
                <div x-show="activeTab === 'temuan'" x-cloak class="space-y-4" role="tabpanel">
                    <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="temuan-heading">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 id="temuan-heading" class="text-base font-semibold text-slate-900">
                                    Hasil Pemeriksaan &amp; Temuan Terkonfirmasi
                                </h2>
                                <p class="mt-0.5 text-xs text-slate-600">
                                    Merah menandakan wajib diperbaiki (Kritis/Tinggi), kuning perlu diperhatikan (Sedang/Rendah), dan abu-abu untuk informasi/verifikasi. Catatan indikasi AI ditampilkan terpisah di tab <strong>Indikasi AI</strong>.
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="activeTab = 'dokumen'"
                                class="inline-flex w-fit shrink-0 items-center rounded-lg border border-teal-300 bg-teal-50 px-3 py-1.5 text-xs font-medium text-teal-900 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                            >
                                Lihat / Buat PDF
                            </button>
                        </div>

                        @if ($versions->isNotEmpty())
                            {{-- Pemilih versi --}}
                            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4">
                                <span class="text-xs font-medium text-slate-500">Pilih Versi:</span>
                                @foreach ($versions as $version)
                                    <button
                                        type="button"
                                        @click="selectedVersionId = {{ (int) $version->id }}; findingCategoryFilter = 'all'"
                                        :class="selectedVersionId === {{ (int) $version->id }}
                                            ? 'bg-slate-900 text-white'
                                            : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                                        class="rounded-md px-2.5 py-1 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-teal-600"
                                    >
                                        {{ $version->versionLabel() }}
                                    </button>
                                @endforeach
                            </div>

                            @foreach ($versions as $version)
                                @php
                                    $vRun = $version->inspectionRuns->first();
                                    $regularFindings = $vRun
                                        ? $vRun->findings->reject(static fn ($f): bool => (bool) $f->is_ai_indicator)->values()
                                        : collect();
                                    $categoriesPresent = $regularFindings
                                        ->map(static fn ($f) => $f->category)
                                        ->unique(static fn ($c): string => $c->value)
                                        ->values();
                                    $redCount = $regularFindings->filter(static fn ($f): bool => $f->highlightTone() === 'red')->count();
                                    $yellowCount = $regularFindings->filter(static fn ($f): bool => $f->highlightTone() === 'yellow')->count();
                                    $infoCount = $regularFindings->filter(static fn ($f): bool => $f->highlightTone() === 'neutral')->count();
                                @endphp

                                <div x-show="selectedVersionId === {{ (int) $version->id }}" class="mt-4 space-y-4">
                                    @if (! $vRun)
                                        <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-600">
                                            Versi {{ $version->versionLabel() }} belum memiliki proses pemeriksaan tercatat.
                                        </div>
                                    @else
                                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-700">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="font-semibold text-slate-900">{{ $vRun->runLabel() }}</span>
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $vRun->status->badgeClass() }}">
                                                    {{ $vRun->status->label() }}
                                                </span>
                                                @if ($vRun->finished_at)
                                                    <span class="text-slate-500">
                                                        Selesai {{ $vRun->finished_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="rounded bg-rose-100 px-2 py-0.5 font-medium text-rose-800">Wajib: {{ $redCount }}</span>
                                                <span class="rounded bg-amber-100 px-2 py-0.5 font-medium text-amber-900">Perhatikan: {{ $yellowCount }}</span>
                                                <span class="rounded bg-slate-200 px-2 py-0.5 font-medium text-slate-700">Info: {{ $infoCount }}</span>
                                            </div>
                                        </div>

                                        @if ($vRun->status === \App\Enums\InspectionRunStatus::Failed && $vRun->last_error_summary)
                                            <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-900">
                                                <strong>Catatan Proses Gagal:</strong> {{ $vRun->last_error_summary }}
                                            </div>
                                        @endif

                                        @if ($regularFindings->isEmpty())
                                            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-6 text-center text-sm text-emerald-900">
                                                Tidak ada temuan terkonfirmasi yang tercatat pada {{ $version->versionLabel() }} ({{ $vRun->runLabel() }}).
                                            </div>
                                        @else
                                            {{-- Filter kategori ringan --}}
                                            <div class="flex flex-wrap gap-1.5">
                                                <button
                                                    type="button"
                                                    @click="findingCategoryFilter = 'all'"
                                                    :class="findingCategoryFilter === 'all' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                                                    class="rounded-full px-2.5 py-1 text-xs font-medium"
                                                >
                                                    Semua ({{ $regularFindings->count() }})
                                                </button>
                                                @foreach ($categoriesPresent as $category)
                                                    @php
                                                        $catCount = $regularFindings->filter(static fn ($f): bool => $f->category->value === $category->value)->count();
                                                    @endphp
                                                    <button
                                                        type="button"
                                                        @click="findingCategoryFilter = @js($category->value)"
                                                        :class="findingCategoryFilter === @js($category->value) ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                                                        class="rounded-full px-2.5 py-1 text-xs font-medium"
                                                    >
                                                        {{ $category->label() }} ({{ $catCount }})
                                                    </button>
                                                @endforeach
                                            </div>

                                            <ul class="space-y-3">
                                                @foreach ($regularFindings as $finding)
                                                    @php
                                                        $tone = $finding->highlightTone();
                                                        $borderClass = match ($tone) {
                                                            'red' => 'border-l-4 border-l-rose-600 border-slate-200',
                                                            'yellow' => 'border-l-4 border-l-amber-500 border-slate-200',
                                                            default => 'border-l-4 border-l-slate-400 border-slate-200',
                                                        };
                                                        $quoteBoxClass = match ($tone) {
                                                            'red' => 'border-rose-200 bg-rose-50/60 text-rose-950',
                                                            'yellow' => 'border-amber-200 bg-amber-50/60 text-amber-950',
                                                            default => 'border-slate-200 bg-slate-50 text-slate-900',
                                                        };
                                                    @endphp
                                                    <li
                                                        x-show="findingCategoryFilter === 'all' || findingCategoryFilter === @js($finding->category->value)"
                                                        class="rounded-lg border {{ $borderClass }} bg-white p-4"
                                                    >
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <span class="rounded bg-slate-900 px-2 py-0.5 font-mono text-xs font-semibold text-white">
                                                                {{ $finding->finding_code }}
                                                            </span>
                                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $finding->severity->badgeClass() }}">
                                                                {{ $finding->severity->label() }}
                                                            </span>
                                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                                                                {{ $finding->category->label() }}
                                                            </span>
                                                            <span class="text-[11px] text-slate-500">
                                                                Sumber: {{ $finding->source_type->label() }}
                                                            </span>
                                                        </div>

                                                        <p class="mt-2 text-xs font-medium text-slate-700">
                                                            Lokasi: {{ $finding->locationLabel() }}
                                                            @if ($finding->page_number !== null)
                                                                &middot; Hlm. {{ $finding->page_number }}
                                                            @endif
                                                        </p>

                                                        @if ($finding->quote_text || $finding->original_text)
                                                            <blockquote class="mt-2 rounded-md border {{ $quoteBoxClass }} px-3 py-2 text-xs leading-relaxed">
                                                                {{ $finding->quote_text ?: $finding->original_text }}
                                                            </blockquote>
                                                        @endif

                                                        <div class="mt-2.5 grid grid-cols-1 gap-2 text-xs sm:grid-cols-2">
                                                            <div>
                                                                <p class="font-semibold text-slate-800">Alasan / Temuan</p>
                                                                <p class="mt-0.5 leading-relaxed text-slate-600">{{ $finding->explanation }}</p>
                                                            </div>
                                                            @if ($finding->suggestion)
                                                                <div>
                                                                    <p class="font-semibold text-slate-800">Saran Perbaikan</p>
                                                                    <p class="mt-0.5 leading-relaxed text-slate-600">{{ $finding->suggestion }}</p>
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <p class="mt-4 text-sm text-slate-500">Belum ada versi dokumen yang tersedia.</p>
                        @endif
                    </section>
                </div>

                {{-- TAB 4: INDIKASI AI (HEURISTIK TERBATAS — TANPA WARNA MERAH) --}}
                <div x-show="activeTab === 'ai'" x-cloak role="tabpanel">
                    <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="ai-heading">
                        <h2 id="ai-heading" class="text-base font-semibold text-slate-900">
                            Indikasi AI (Heuristik Terbatas)
                        </h2>

                        <div class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-3.5 text-xs leading-relaxed text-amber-900">
                            <strong>Catatan Penting:</strong> Sinyal pada bagian ini bersifat heuristik terbatas sebagai bahan verifikasi awal pembimbing, <strong>bukan bukti atau tuduhan</strong> penggunaan AI. Catatan ini <strong>ikut disertakan pada bagian terpisah di PDF otomatis awal</strong> (berlabel netral dengan aksen kuning warning), sedangkan PDF tambahan di tab <strong>Dokumen</strong> khusus berisi komentar pembimbing.
                        </div>

                        @if ($versions->isNotEmpty())
                            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4">
                                <span class="text-xs font-medium text-slate-500">Pilih Versi:</span>
                                @foreach ($versions as $version)
                                    <button
                                        type="button"
                                        @click="selectedVersionId = {{ (int) $version->id }}"
                                        :class="selectedVersionId === {{ (int) $version->id }}
                                            ? 'bg-slate-900 text-white'
                                            : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                                        class="rounded-md px-2.5 py-1 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-teal-600"
                                    >
                                        {{ $version->versionLabel() }}
                                    </button>
                                @endforeach
                            </div>

                            @foreach ($versions as $version)
                                @php
                                    $vRun = $version->inspectionRuns->first();
                                    $aiFindings = $vRun
                                        ? $vRun->findings->filter(static fn ($f): bool => (bool) $f->is_ai_indicator)->values()
                                        : collect();
                                @endphp
                                <div x-show="selectedVersionId === {{ (int) $version->id }}" class="mt-4">
                                    @if (! $vRun)
                                        <p class="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-600">
                                            Belum ada proses pemeriksaan untuk {{ $version->versionLabel() }}.
                                        </p>
                                    @elseif ($aiFindings->isEmpty())
                                        <p class="rounded-lg border border-slate-200 bg-slate-50 p-6 text-center text-sm text-slate-600">
                                            Tidak ada sinyal heuristik indikasi AI yang tercatat pada {{ $version->versionLabel() }} ({{ $vRun->runLabel() }}).
                                        </p>
                                    @else
                                        <ul class="space-y-3">
                                            @foreach ($aiFindings as $finding)
                                                <li class="rounded-lg border border-slate-300 border-l-4 border-l-slate-500 bg-white p-4">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="rounded bg-slate-700 px-2 py-0.5 font-mono text-xs font-semibold text-white">
                                                            {{ $finding->finding_code }}
                                                        </span>
                                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-800 ring-1 ring-inset ring-slate-300">
                                                            Perlu Verifikasi Pembimbing
                                                        </span>
                                                        <span class="text-[11px] text-slate-500">
                                                            {{ $finding->source_type->label() }}
                                                        </span>
                                                    </div>

                                                    <p class="mt-2 text-xs font-medium text-slate-700">
                                                        Lokasi: {{ $finding->locationLabel() }}
                                                        @if ($finding->page_number !== null)
                                                            &middot; Hlm. {{ $finding->page_number }}
                                                        @endif
                                                    </p>

                                                    @if ($finding->quote_text || $finding->original_text)
                                                        <blockquote class="mt-2 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs leading-relaxed text-slate-800">
                                                            {{ $finding->quote_text ?: $finding->original_text }}
                                                        </blockquote>
                                                    @endif

                                                    <div class="mt-2.5 grid grid-cols-1 gap-2 text-xs sm:grid-cols-2">
                                                        <div>
                                                            <p class="font-semibold text-slate-800">Penjelasan Sinyal</p>
                                                            <p class="mt-0.5 leading-relaxed text-slate-600">{{ $finding->explanation }}</p>
                                                        </div>
                                                        @if ($finding->suggestion)
                                                            <div>
                                                                <p class="font-semibold text-slate-800">Saran Tindak Lanjut</p>
                                                                <p class="mt-0.5 leading-relaxed text-slate-600">{{ $finding->suggestion }}</p>
                                                            </div>
                                                        @endif
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <p class="mt-4 text-sm text-slate-500">Belum ada versi dokumen yang tersedia.</p>
                        @endif
                    </section>
                </div>

                {{-- TAB 5: KOMENTAR PEMBIMBING --}}
                <div x-show="activeTab === 'komentar'" x-cloak role="tabpanel">
                    <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="komentar-heading">
                        <h2 id="komentar-heading" class="text-base font-semibold text-slate-900">
                            Komentar &amp; Catatan Pembimbing
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Tambahkan arahan umum, catatan spesifik pada temuan terkonfirmasi, atau tinjauan manual atas indikasi AI. Catatan yang ditandai dapat dipilih saat menyusun PDF tambahan.
                        </p>

                        @if ($versions->isNotEmpty())
                            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4">
                                <span class="text-xs font-medium text-slate-500">Pilih Versi:</span>
                                @foreach ($versions as $version)
                                    <button
                                        type="button"
                                        @click="selectedVersionId = {{ (int) $version->id }}"
                                        :class="selectedVersionId === {{ (int) $version->id }}
                                            ? 'bg-slate-900 text-white'
                                            : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                                        class="rounded-md px-2.5 py-1 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-teal-600"
                                    >
                                        {{ $version->versionLabel() }} ({{ $version->adminComments->count() }})
                                    </button>
                                @endforeach
                            </div>

                            @foreach ($versions as $version)
                                @php
                                    $isOldForVersion = $oldVersionId !== null && (int) $oldVersionId === (int) $version->id;
                                    $vRun = $version->inspectionRuns->first();
                                    $vRegularFindings = $vRun
                                        ? $vRun->findings->reject(static fn ($f): bool => (bool) $f->is_ai_indicator)->values()
                                        : collect();
                                    $vAiFindings = $vRun
                                        ? $vRun->findings->filter(static fn ($f): bool => (bool) $f->is_ai_indicator)->values()
                                        : collect();
                                    $formCommentType = $isOldForVersion
                                        ? (string) old('comment_type', \App\Enums\AdminCommentType::General->value)
                                        : \App\Enums\AdminCommentType::General->value;
                                    $formFindingId = $isOldForVersion ? (string) old('finding_id', '') : '';
                                    $formCommentText = $isOldForVersion ? (string) old('comment_text', '') : '';
                                    $formIncludeInPdf = $isOldForVersion ? (bool) old('include_in_pdf', true) : true;
                                @endphp

                                <div x-show="selectedVersionId === {{ (int) $version->id }}" class="mt-4 space-y-5">
                                    @if (! $submission->isDeleting())
                                        <form
                                            method="POST"
                                            action="{{ route('admin.submissions.comments.store', [$submission, $version]) }}"
                                            x-data="{ commentType: @js($formCommentType) }"
                                            class="space-y-4 rounded-lg border border-slate-200 bg-slate-50 p-4"
                                        >
                                            @csrf
                                            <input type="hidden" name="submitted_version_id" value="{{ $version->id }}">

                                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                <div>
                                                    <label for="comment_type_{{ $version->id }}" class="block text-xs font-semibold text-slate-800">
                                                        Jenis Catatan
                                                    </label>
                                                    <select
                                                        id="comment_type_{{ $version->id }}"
                                                        name="comment_type"
                                                        x-model="commentType"
                                                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                                                    >
                                                        @foreach ($commentTypes as $type)
                                                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                                                        @endforeach
                                                    </select>
                                                    @if ($isOldForVersion)
                                                        @error('comment_type')
                                                            <p class="mt-1 text-xs text-rose-700">{{ $message }}</p>
                                                        @enderror
                                                    @endif
                                                </div>

                                                <div x-show="commentType !== 'general'">
                                                    <label for="finding_id_{{ $version->id }}" class="block text-xs font-semibold text-slate-800">
                                                        Tautkan ke Item
                                                    </label>

                                                    <template x-if="commentType === 'finding_note'">
                                                        <select
                                                            id="finding_id_{{ $version->id }}"
                                                            name="finding_id"
                                                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                                                        >
                                                            <option value="">-- Pilih temuan terkonfirmasi --</option>
                                                            @foreach ($vRegularFindings as $finding)
                                                                <option value="{{ $finding->id }}" @selected($formFindingId === (string) $finding->id)>
                                                                    {{ $finding->finding_code }} — {{ $finding->category->label() }} ({{ $finding->locationLabel() }})
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </template>

                                                    <template x-if="commentType === 'ai_review'">
                                                        <select
                                                            id="finding_id_{{ $version->id }}"
                                                            name="finding_id"
                                                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                                                        >
                                                            <option value="">-- Tinjauan AI umum (tanpa tautan item) --</option>
                                                            @foreach ($vAiFindings as $finding)
                                                                <option value="{{ $finding->id }}" @selected($formFindingId === (string) $finding->id)>
                                                                    {{ $finding->finding_code }} — {{ $finding->locationLabel() }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </template>

                                                    @if ($isOldForVersion)
                                                        @error('finding_id')
                                                            <p class="mt-1 text-xs text-rose-700">{{ $message }}</p>
                                                        @enderror
                                                    @endif
                                                </div>
                                            </div>

                                            <div>
                                                <label for="comment_text_{{ $version->id }}" class="block text-xs font-semibold text-slate-800">
                                                    Isi Komentar / Catatan Pembimbing
                                                </label>
                                                <textarea
                                                    id="comment_text_{{ $version->id }}"
                                                    name="comment_text"
                                                    rows="3"
                                                    maxlength="2000"
                                                    required
                                                    placeholder="Tuliskan arahan perbaikan yang jelas dan konstruktif untuk siswa..."
                                                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                                                >{{ $formCommentText }}</textarea>
                                                @if ($isOldForVersion)
                                                    @error('comment_text')
                                                        <p class="mt-1 text-xs text-rose-700">{{ $message }}</p>
                                                    @enderror
                                                @endif
                                            </div>

                                            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                                <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                                                    <input type="hidden" name="include_in_pdf" value="0">
                                                    <input
                                                        type="checkbox"
                                                        name="include_in_pdf"
                                                        value="1"
                                                        @checked($formIncludeInPdf)
                                                        class="h-4 w-4 rounded border-slate-300 text-teal-700 focus:ring-teal-600"
                                                    >
                                                    <span>Tandai default untuk disertakan dalam PDF tambahan</span>
                                                </label>

                                                <button
                                                    type="submit"
                                                    class="inline-flex items-center justify-center rounded-lg bg-teal-700 px-4 py-2 text-xs font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                                >
                                                    Simpan Komentar {{ $version->versionLabel() }}
                                                </button>
                                            </div>
                                        </form>
                                    @endif

                                    @if ($version->adminComments->isEmpty())
                                        <p class="rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
                                            Belum ada komentar pembimbing pada {{ $version->versionLabel() }}.
                                        </p>
                                    @else
                                        <ul class="space-y-3">
                                            @foreach ($version->adminComments as $comment)
                                                @php
                                                    $commentBadge = match ($comment->comment_type) {
                                                        \App\Enums\AdminCommentType::FindingNote => 'bg-amber-100 text-amber-900 ring-amber-300',
                                                        \App\Enums\AdminCommentType::AiReview => 'bg-slate-200 text-slate-800 ring-slate-300',
                                                        default => 'bg-teal-100 text-teal-900 ring-teal-300',
                                                    };
                                                @endphp
                                                <li class="rounded-lg border border-slate-200 bg-white p-4">
                                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $commentBadge }}">
                                                                {{ $comment->comment_type->label() }}
                                                            </span>
                                                            @if ($comment->finding)
                                                                <span class="rounded bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-semibold text-slate-800">
                                                                    {{ $comment->finding->finding_code }}
                                                                </span>
                                                            @endif
                                                            @if ($comment->include_in_pdf)
                                                                <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-800 ring-1 ring-inset ring-emerald-200">
                                                                    Siap PDF Tambahan
                                                                </span>
                                                            @endif
                                                        </div>
                                                        <span class="text-[11px] text-slate-500">
                                                            {{ $comment->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB
                                                        </span>
                                                    </div>
                                                    <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-800">{{ $comment->comment_text }}</p>
                                                    <p class="mt-1.5 text-[11px] text-slate-500">
                                                        Oleh {{ $comment->user?->name ?? 'Pembimbing' }}
                                                    </p>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <p class="mt-4 text-sm text-slate-500">Belum ada versi dokumen yang tersedia.</p>
                        @endif
                    </section>
                </div>

                {{-- TAB 6: DOKUMEN (DOCX ASLI, PDF PEMERIKSAAN, & BUAT PDF TAMBAHAN) --}}
                <div x-show="activeTab === 'dokumen'" x-cloak role="tabpanel">
                    <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="dokumen-heading">
                        <h2 id="dokumen-heading" class="text-base font-semibold text-slate-900">
                            Dokumen Word &amp; Laporan PDF Pemeriksaan
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Semua dokumen tersimpan di penyimpanan privat. Laporan PDF bersifat <em>append-only</em>: PDF tambahan baru tidak menimpa PDF otomatis awal.
                        </p>

                        @if ($versions->isNotEmpty())
                            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4">
                                <span class="text-xs font-medium text-slate-500">Pilih Versi:</span>
                                @foreach ($versions as $version)
                                    <button
                                        type="button"
                                        @click="selectedVersionId = {{ (int) $version->id }}"
                                        :class="selectedVersionId === {{ (int) $version->id }}
                                            ? 'bg-slate-900 text-white'
                                            : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'"
                                        class="rounded-md px-2.5 py-1 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-teal-600"
                                    >
                                        {{ $version->versionLabel() }}
                                    </button>
                                @endforeach
                            </div>

                            @foreach ($versions as $version)
                                @php
                                    $vRun = $version->inspectionRuns->first();
                                    $vRegularFindings = $vRun
                                        ? $vRun->findings->reject(static fn ($f): bool => (bool) $f->is_ai_indicator)->values()
                                        : collect();
                                    $vAiFindings = $vRun
                                        ? $vRun->findings->filter(static fn ($f): bool => (bool) $f->is_ai_indicator)->values()
                                        : collect();
                                    $vComments = $version->adminComments;
                                    $isOldForRun = $vRun && $oldRunId !== null && (int) $oldRunId === (int) $vRun->id;
                                    $oldFindingIds = $isOldForRun
                                        ? array_map('intval', (array) old('finding_ids', []))
                                        : [];
                                    $oldCommentIds = $isOldForRun
                                        ? array_map('intval', (array) old('comment_ids', []))
                                        : [];
                                @endphp

                                <div x-show="selectedVersionId === {{ (int) $version->id }}" class="mt-4 space-y-5">
                                    {{-- DOCX Asli --}}
                                    <div class="flex flex-col gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                                Dokumen Asli {{ $version->versionLabel() }} (.docx)
                                            </p>
                                            <p class="mt-0.5 break-all text-sm font-medium text-slate-900">{{ $version->source_filename }}</p>
                                            <p class="mt-0.5 text-xs text-slate-600">
                                                {{ $version->formattedFileSize() }} &middot;
                                                <span class="font-mono" title="{{ $version->sha256 }}">SHA-256: {{ substr($version->sha256, 0, 16) }}&hellip;</span>
                                            </p>
                                        </div>
                                        <a
                                            href="{{ route('admin.submissions.versions.download', [$submission, $version]) }}"
                                            class="inline-flex shrink-0 items-center justify-center rounded-lg border border-teal-300 bg-teal-50 px-3.5 py-2 text-xs font-semibold text-teal-900 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                        >
                                            Unduh DOCX
                                        </a>
                                    </div>

                                    {{-- Riwayat PDF semua run versi ini --}}
                                    <div>
                                        <h3 class="text-sm font-semibold text-slate-900">
                                            Arsip Laporan PDF Pemeriksaan ({{ $version->versionLabel() }})
                                        </h3>

                                        @php
                                            $hasAnyPdf = $version->inspectionRuns->contains(static fn ($r): bool => $r->pdfReports->isNotEmpty());
                                        @endphp

                                        @if (! $hasAnyPdf)
                                            <p class="mt-2 rounded-lg border border-dashed border-slate-300 p-4 text-center text-xs text-slate-500">
                                                Belum ada dokumen PDF yang diterbitkan untuk {{ $version->versionLabel() }}.
                                            </p>
                                        @else
                                            <ul class="mt-2 space-y-2.5">
                                                @foreach ($version->inspectionRuns as $run)
                                                    @foreach ($run->pdfReports as $pdf)
                                                        <li class="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-3.5 sm:flex-row sm:items-center sm:justify-between">
                                                            <div class="space-y-1">
                                                                <div class="flex flex-wrap items-center gap-2">
                                                                    <span class="rounded bg-slate-900 px-2 py-0.5 font-mono text-xs font-semibold text-white">
                                                                        {{ $pdf->reportLabel() }}
                                                                    </span>
                                                                    <span class="text-xs font-medium text-slate-700">
                                                                        {{ $run->runLabel() }} &middot; {{ $pdf->report_type->label() }}
                                                                    </span>
                                                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $pdf->status->badgeClass() }}">
                                                                        {{ $pdf->status->label() }}
                                                                    </span>
                                                                    @if ($pdf->includes_ai_indicators)
                                                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-800 ring-1 ring-inset ring-slate-300">
                                                                            Memuat Indikasi AI
                                                                        </span>
                                                                    @endif
                                                                </div>
                                                                <p class="text-[11px] text-slate-500">
                                                                    {{ $pdf->findings_count }} temuan &middot; {{ $pdf->comments_count }} komentar &middot;
                                                                    {{ $pdf->formattedFileSize() }} &middot;
                                                                    {{ $pdf->generated_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? 'Belum terbit' }} WIB
                                                                    @if ($pdf->generator)
                                                                        &middot; oleh {{ $pdf->generator->name }}
                                                                    @endif
                                                                </p>
                                                                @if ($pdf->status === \App\Enums\PdfReportStatus::Failed && $pdf->generation_error)
                                                                    <p class="text-xs text-rose-700">{{ $pdf->generation_error }}</p>
                                                                @endif
                                                            </div>

                                                            @if ($pdf->status === \App\Enums\PdfReportStatus::Completed && $pdf->pdf_path)
                                                                <a
                                                                    href="{{ route('admin.submissions.runs.pdf.download', [$submission, $version, $run, $pdf]) }}"
                                                                    class="inline-flex shrink-0 items-center justify-center rounded-lg border border-teal-300 bg-teal-50 px-3 py-1.5 text-xs font-semibold text-teal-900 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                                                >
                                                                    Unduh {{ $pdf->reportLabel() }}
                                                                </a>
                                                            @endif
                                                        </li>
                                                    @endforeach
                                                @endforeach
                                            </ul>
                                        @endif
                                    </div>

                                   {{-- Form Buat PDF Tambahan Pembimbing --}}
                                    @if (! $submission->isDeleting() && $vRun && $vRun->status === \App\Enums\InspectionRunStatus::Completed)
                                        <form
                                            method="POST"
                                            action="{{ route('admin.submissions.runs.pdf.store', [$submission, $version, $vRun]) }}"
                                            class="space-y-4 rounded-lg border border-teal-200 bg-teal-50/40 p-4"
                                        >
                                            @csrf
                                            <input type="hidden" name="submitted_version_id" value="{{ $version->id }}">
                                            <input type="hidden" name="submitted_run_id" value="{{ $vRun->id }}">

                                            <div>
                                                <h3 class="text-sm font-semibold text-slate-900">
                                                    Buat PDF Tambahan Pembimbing ({{ $version->versionLabel() }} &middot; {{ $vRun->runLabel() }})
                                                </h3>
                                                <p class="mt-0.5 text-xs text-slate-600">
                                                    Pilih komentar pembimbing untuk diterbitkan sebagai PDF tambahan terpisah tanpa menimpa PDF Otomatis Awal. Seluruh temuan pemeriksaan otomatis dan sinyal indikasi AI sudah tercantum pada PDF Otomatis Awal.
                                                </p>
                                            </div>

                                            @if ($isOldForRun)
                                                @error('comment_ids')
                                                    <p class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">{{ $message }}</p>
                                                @enderror
                                                @error('comment_ids.*')
                                                    <p class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">{{ $message }}</p>
                                                @enderror
                                            @endif

                                            {{-- Komentar pembimbing --}}
                                            <div>
                                                <p class="text-xs font-semibold text-slate-800">
                                                    Komentar Pembimbing ({{ $vComments->count() }})
                                                </p>
                                                @if ($vComments->isEmpty())
                                                    <p class="mt-1.5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                                        Belum ada komentar pembimbing pada {{ $version->versionLabel() }}. Tambahkan komentar terlebih dahulu agar PDF tambahan dapat diterbitkan.
                                                    </p>
                                                @else
                                                    <div class="mt-2 max-h-48 space-y-1.5 overflow-y-auto rounded-md border border-slate-200 bg-white p-2.5">
                                                        @foreach ($vComments as $comment)
                                                            @php
                                                                $checked = $isOldForRun
                                                                    ? in_array((int) $comment->id, $oldCommentIds, true)
                                                                    : (bool) $comment->include_in_pdf;
                                                            @endphp
                                                            <label class="flex cursor-pointer items-start gap-2 rounded px-1.5 py-1 text-xs hover:bg-slate-50">
                                                                <input
                                                                    type="checkbox"
                                                                    name="comment_ids[]"
                                                                    value="{{ $comment->id }}"
                                                                    @checked($checked)
                                                                    class="mt-0.5 h-4 w-4 rounded border-slate-300 text-teal-700 focus:ring-teal-600"
                                                                >
                                                                <span class="min-w-0 text-slate-700">
                                                                    <strong>{{ $comment->comment_type->label() }}:</strong>
                                                                    {{ \Illuminate\Support\Str::limit($comment->comment_text, 120) }}
                                                                </span>
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>

                                            <div class="flex justify-end">
                                                <button
                                                    type="submit"
                                                    @disabled($vComments->isEmpty())
                                                    class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-teal-600 {{ $vComments->isEmpty() ? 'cursor-not-allowed bg-slate-300 text-slate-600' : 'bg-teal-700 text-white hover:bg-teal-800' }}"
                                                >
                                                    Buat PDF Tambahan Baru
                                                </button>
                                            </div>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <p class="mt-4 text-sm text-slate-500">Belum ada versi dokumen yang tersedia.</p>
                        @endif
                    </section>
                </div>
            </div>

            {{-- Kolom samping --}}
            <aside class="space-y-6">
                {{-- Kontrol Persetujuan --}}
                <section class="rounded-xl border border-slate-200 bg-white p-5" aria-labelledby="kontrol-heading">
                    <h2 id="kontrol-heading" class="text-base font-semibold text-slate-900">
                        Kontrol Persetujuan &amp; Revisi
                    </h2>

                    @if ($submission->isDeleting())
                        <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900">
                            Pengajuan ini sedang dalam proses penghapusan. Kontrol persetujuan dan pembukaan kembali dinonaktifkan.
                        </div>
                    @elseif ($submission->isApproved())
                        <div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">
                            Laporan sudah <strong>disetujui</strong>. Siswa tidak dapat mengunggah revisi baru sampai pengajuan dibuka kembali.
                        </div>
                        <button
                            type="button"
                            class="mt-4 inline-flex w-full items-center justify-center rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm font-medium text-amber-900 hover:bg-amber-100 focus:outline-none focus:ring-2 focus:ring-amber-600"
                            @click="reopenModalOpen = true"
                        >
                            Buka Kembali untuk Revisi
                        </button>
                    @else
                        <p class="mt-2 text-sm text-slate-600">
                            Saat ini siswa masih dapat mengunggah revisi baru melalui tautan privatnya. Setujui laporan bila dokumen sudah final.
                        </p>
                        <button
                            type="button"
                            class="mt-4 inline-flex w-full items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                            @click="approveModalOpen = true"
                        >
                            Setujui &amp; Kunci Laporan
                        </button>
                    @endif

                    <div class="mt-4 border-t border-slate-100 pt-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-700">
                            Tautan Privat Siswa
                        </h3>
                        <p class="mt-1 text-xs leading-relaxed text-slate-500">
                            Demi keamanan, token asli disimpan sebagai hash satu arah sehingga tidak dapat dilihat kembali. Jika siswa lupa tautannya, terbitkan ulang token baru agar tidak terjadi unggahan ganda.
                        </p>

                        @if ($submission->isDeleting())
                            <p class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">
                                Penerbitan ulang tautan dinonaktifkan selama proses penghapusan.
                            </p>
                        @else
                            <button
                                type="button"
                                class="mt-3 inline-flex w-full items-center justify-center rounded-lg border border-teal-300 bg-teal-50 px-4 py-2 text-sm font-medium text-teal-900 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                @click="regenerateLinkModalOpen = true"
                            >
                                Terbitkan Ulang Tautan Privat
                            </button>
                        @endif

                        <a
                            href="{{ route('admin.access-links.index', ['q' => $submission->reference_number]) }}"
                            class="mt-2 inline-flex w-full items-center justify-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        >
                            Buka di Menu Tautan Privat
                        </a>
                    </div>
                </section>

                {{-- Acuan Juknis Terkunci --}}
                <section class="rounded-xl border border-slate-200 bg-white p-5" aria-labelledby="juknis-heading">
                    <h2 id="juknis-heading" class="text-base font-semibold text-slate-900">
                        Acuan Juknis Terkunci
                    </h2>

                    @if ($submission->juknisVersion)
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <span class="font-mono text-sm font-semibold text-slate-900">
                                Versi {{ $submission->juknisVersion->version_number }}
                            </span>
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $submission->juknisVersion->status->badgeClass() }}">
                                {{ $submission->juknisVersion->status->label() }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-slate-700">{{ $submission->juknisVersion->title }}</p>
                        <p class="mt-2 text-xs text-slate-500">
                            Acuan ini tetap terkunci untuk pengajuan ini meskipun juknis baru diaktifkan atau pengajuan dibuka kembali.
                        </p>
                        <a
                            href="{{ route('admin.juknis.show', $submission->juknisVersion) }}"
                            class="mt-3 inline-flex w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        >
                            Lihat Juknis &amp; Aturan
                        </a>
                    @else
                        <p class="mt-2 text-sm text-slate-500">Data versi juknis tidak tersedia.</p>
                    @endif
                </section>

                {{-- Riwayat Notifikasi --}}
                <section class="rounded-xl border border-slate-200 bg-white p-5" aria-labelledby="notif-heading">
                    <h2 id="notif-heading" class="text-base font-semibold text-slate-900">
                        Riwayat Notifikasi
                    </h2>

                    @if ($notifications->isEmpty())
                        <p class="mt-3 text-sm text-slate-500">Belum ada notifikasi untuk pengajuan ini.</p>
                    @else
                        <ul class="mt-3 divide-y divide-slate-100">
                            @foreach ($notifications as $notification)
                                <li class="py-3 first:pt-0 last:pb-0">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $notification->notification_type->badgeClass() }}">
                                            {{ $notification->notification_type->label() }}
                                        </span>
                                        <span class="text-[11px] font-medium {{ $notification->isRead() ? 'text-slate-400' : 'text-rose-700' }}">
                                            {{ $notification->isRead() ? 'Dibaca' : 'Baru' }}
                                        </span>
                                    </div>
                                    <p class="mt-1.5 text-sm font-medium text-slate-900">{{ $notification->title }}</p>
                                    <p class="mt-0.5 text-xs text-slate-600">{{ $notification->message }}</p>
                                    <p class="mt-1 text-[11px] text-slate-400">
                                        {{ $notification->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                {{-- Hapus Pengajuan Permanen --}}
                <section class="rounded-xl border border-rose-200 bg-rose-50/40 p-5" aria-labelledby="hapus-heading">
                    <h2 id="hapus-heading" class="text-base font-semibold text-rose-900">
                        Hapus Pengajuan Permanen
                    </h2>
                    <p class="mt-1.5 text-xs leading-relaxed text-rose-800">
                        Menghapus pengajuan akan menghapus seluruh versi DOCX, laporan PDF, temuan, komentar pembimbing, dan notifikasi terkait. Data versi juknis tetap utuh.
                    </p>
                    <button
                        type="button"
                        class="mt-4 inline-flex w-full items-center justify-center rounded-lg border border-rose-300 bg-white px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-600 hover:text-white focus:outline-none focus:ring-2 focus:ring-rose-600"
                        @click="deleteModalOpen = true"
                    >
                        Hapus Pengajuan
                    </button>
                </section>
            </aside>
        </div>

        {{-- Modal konfirmasi Setujui --}}
        <div
            x-show="approveModalOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="approve-modal-title"
            @click.self="approveModalOpen = false"
        >
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                <h2 id="approve-modal-title" class="text-base font-semibold text-slate-900">
                    Setujui &amp; Kunci Pengajuan?
                </h2>
                <p class="mt-2 text-sm text-slate-600">
                    Pengajuan <strong>{{ $submission->reference_number }}</strong> atas nama <strong>{{ $submission->student_name }}</strong> akan ditandai <strong>Disetujui</strong>. Upload revisi siswa otomatis dikunci sampai Anda membukanya kembali.
                </p>

                <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        @click="approveModalOpen = false"
                    >
                        Batal
                    </button>
                    <form method="POST" action="{{ route('admin.submissions.approve', $submission) }}">
                        @csrf
                        <button
                            type="submit"
                            class="w-full rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 sm:w-auto"
                        >
                            Ya, Setujui Laporan
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal konfirmasi Buka Kembali --}}
        <div
            x-show="reopenModalOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="reopen-modal-title"
            @click.self="reopenModalOpen = false"
        >
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                <h2 id="reopen-modal-title" class="text-base font-semibold text-slate-900">
                    Buka Kembali untuk Revisi?
                </h2>
                <p class="mt-2 text-sm text-slate-600">
                    Status pengajuan <strong>{{ $submission->reference_number }}</strong> akan diubah menjadi <strong>Dibuka Kembali</strong>. Siswa dapat mengunggah versi revisi baru menggunakan tautan privat yang sama dengan acuan juknis awal (<strong>Versi {{ $submission->juknisVersion?->version_number ?? '-' }}</strong>).
                </p>

                <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        @click="reopenModalOpen = false"
                    >
                        Batal
                    </button>
                    <form method="POST" action="{{ route('admin.submissions.reopen', $submission) }}">
                        @csrf
                        <button
                            type="submit"
                            class="w-full rounded-lg bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-600 sm:w-auto"
                        >
                            Ya, Buka Kembali
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal konfirmasi Terbitkan Ulang Tautan Privat --}}
    @unless ($submission->isDeleting())
        <div
            x-show="regenerateLinkModalOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="regenerate-link-modal-title"
            @click.self="regenerateLinkModalOpen = false"
        >
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                <h2 id="regenerate-link-modal-title" class="text-base font-semibold text-slate-900">
                    Terbitkan Ulang Tautan Privat?
                </h2>
                <p class="mt-2 text-sm text-slate-600">
                    Token baru akan dibuat untuk <strong>{{ $submission->reference_number }}</strong> atas nama <strong>{{ $submission->student_name }}</strong> ({{ $submission->class_name }}, {{ $versions->count() }} versi tersimpan).
                </p>
                <p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs leading-relaxed text-amber-900">
                    Tautan dan token lama akan <strong>langsung tidak berlaku</strong>. Token baru hanya ditampilkan <strong>satu kali</strong> setelah konfirmasi ini — pastikan Anda langsung menyalinnya dan mengirimkannya secara manual kepada siswa yang terverifikasi.
                </p>

                <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        @click="regenerateLinkModalOpen = false"
                    >
                        Batal
                    </button>
                    <form method="POST" action="{{ route('admin.access-links.regenerate', $submission) }}">
                        @csrf
                        <input type="hidden" name="redirect_to" value="show">
                        <button
                            type="submit"
                            class="w-full rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 sm:w-auto"
                        >
                            Ya, Terbitkan Ulang
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endunless

        {{-- Modal konfirmasi Hapus Permanen --}}
        <div
            x-show="deleteModalOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="delete-modal-title"
            @click.self="deleteModalOpen = false"
        >
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                <h2 id="delete-modal-title" class="text-base font-semibold text-rose-900">
                    Hapus Pengajuan Secara Permanen?
                </h2>
                <p class="mt-2 text-sm text-slate-600">
                    Tindakan ini tidak dapat dibatalkan. Seluruh versi DOCX, PDF pemeriksaan, temuan, dan komentar untuk <strong>{{ $submission->reference_number }}</strong> akan dihapus dari penyimpanan privat dan database.
                </p>

                <form method="POST" action="{{ route('admin.submissions.destroy', $submission) }}" class="mt-4 space-y-4">
                    @csrf
                    @method('DELETE')

                    <div>
                        <label for="confirm_reference" class="block text-xs font-semibold text-slate-800">
                            Ketik <span class="font-mono text-rose-700">{{ $submission->reference_number }}</span> untuk konfirmasi
                        </label>
                        <input
                            id="confirm_reference"
                            name="confirm_reference"
                            type="text"
                            value="{{ old('confirm_reference') }}"
                            required
                            autocomplete="off"
                            placeholder="{{ $submission->reference_number }}"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase text-slate-900 focus:border-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-600/20"
                        >
                        @error('confirm_reference')
                            <p class="mt-1 text-xs text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                            @click="deleteModalOpen = false"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="w-full rounded-lg bg-rose-700 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-600 sm:w-auto"
                        >
                            Ya, Hapus Permanen
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-layouts.admin>