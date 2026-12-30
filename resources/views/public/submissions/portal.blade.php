@php
    $latestVersion = $versions->first();
    $nextVersionNumber = ((int) ($versions->max('version_number') ?? 0)) + 1;
    $latestPdfs = $latestVersion ? ($pdfsByVersion[$latestVersion->getKey()] ?? []) : [];
    $primaryPdf = $latestPdfs[0] ?? null;
    $extraLatestPdfs = count($latestPdfs) > 1 ? array_slice($latestPdfs, 1) : [];
@endphp

<x-layouts.public
    title="Portal Laporan {{ $submission->reference_number }} — SIRAPI"
    subtitle="Portal Privat Siswa"
>
    <div class="space-y-6">
        <section class="sirapi-fade-up rounded-2xl border border-slate-200/90 bg-white p-5 shadow-xs sm:p-7">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs font-bold tracking-wider text-slate-600">
                            {{ $submission->reference_number }}
                        </span>
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $submission->status->badgeClass() }}">
                            {{ $submission->status->label() }}
                        </span>
                    </div>
                    <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                        {{ $submission->student_name }}
                    </h1>
                    <p class="text-sm text-slate-600">
                        {{ $submission->class_name }} &bull; NIS {{ $submission->nis }} &bull; {{ $submission->internship_place }}
                    </p>
                </div>

                <div class="shrink-0 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-left sm:max-w-xs sm:text-right">
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                        Acuan Juknis Terkunci
                    </div>
                    <div class="mt-0.5 text-sm font-bold text-slate-900">
                        Versi {{ $submission->juknisVersion?->version_number ?? '-' }}
                    </div>
                    <div class="mt-0.5 text-xs text-slate-600">
                        {{ $submission->juknisVersion?->title ?? 'Pedoman PKL' }}
                    </div>
                </div>
            </div>

            <dl class="mt-5 grid grid-cols-1 gap-3 border-t border-slate-200 pt-5 text-sm sm:grid-cols-3">
                <div class="rounded-xl bg-slate-50 px-3.5 py-3">
                    <dt class="text-xs font-medium text-slate-500">Nomor WhatsApp</dt>
                    <dd class="mt-0.5 font-semibold text-slate-800">{{ $submission->maskedWhatsapp() }}</dd>
                </div>
                <div class="rounded-xl bg-slate-50 px-3.5 py-3">
                    <dt class="text-xs font-medium text-slate-500">Versi Terbaru</dt>
                    <dd class="mt-0.5 font-semibold text-slate-800">
                        {{ $latestVersion?->versionLabel() ?? '-' }}
                        <span class="font-normal text-slate-500">({{ $versions->count() }} unggahan)</span>
                    </dd>
                </div>
                <div class="rounded-xl bg-slate-50 px-3.5 py-3">
                    <dt class="text-xs font-medium text-slate-500">Status Pengajuan</dt>
                    <dd class="mt-0.5 font-semibold text-slate-800">
                        @if ($submission->isApproved())
                            Disetujui &amp; Dikunci
                        @elseif ($submission->isReopened())
                            Dibuka Kembali untuk Revisi
                        @else
                            Aktif Menerima Revisi
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        @if ($latestVersion)
            <section class="sirapi-fade-up sirapi-delay-1 rounded-2xl border border-teal-200/80 bg-white p-5 shadow-xs sm:p-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-lg bg-teal-700 px-2.5 py-0.5 text-xs font-bold text-white">
                                {{ $latestVersion->versionLabel() }} Terbaru
                            </span>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $latestVersion->processing_status->badgeClass() }}">
                                {{ $latestVersion->processing_status->label() }}
                            </span>
                        </div>
                        <h2 class="text-base font-semibold text-slate-900 break-words">
                            {{ $latestVersion->source_filename }}
                        </h2>
                        <p class="text-xs leading-relaxed text-slate-600 sm:text-sm">
                            {{ $latestVersion->processing_status->studentHint() }}
                        </p>
                        <p class="text-xs text-slate-500">
                            {{ $latestVersion->formattedFileSize() }} &bull; Diunggah {{ $latestVersion->uploaded_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB
                        </p>
                    </div>

                    <div class="flex flex-col gap-2 sm:shrink-0 sm:min-w-[230px]">
                        <a
                            href="{{ route('submissions.versions.download', ['token' => $token, 'versionNumber' => $latestVersion->version_number]) }}"
                            class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 shadow-xs transition hover:border-teal-400 hover:bg-teal-50 hover:text-teal-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
                        >
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                            </svg>
                            Unduh DOCX Terbaru
                        </a>

                        @if ($primaryPdf)
                            <a
                                href="{{ $primaryPdf['download_url'] }}"
                                class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-teal-700 px-4 py-2 text-sm font-semibold text-white shadow-xs transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2"
                            >
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m.75 12 3 3m0 0 3-3m-3 3v-6m-1.5-9H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                </svg>
                                Unduh Hasil ({{ $primaryPdf['short_label'] }})
                            </a>
                            <p class="text-center text-[11px] leading-snug text-slate-600">
                                {{ $primaryPdf['type_label'] }}
                                @if ($primaryPdf['generated_at'])
                                    &bull; {{ $primaryPdf['generated_at']->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                @endif
                                @if ($primaryPdf['includes_ai_indicators'])
                                    <span class="mt-0.5 block text-slate-500">Memuat catatan tinjauan tambahan pembimbing.</span>
                                @endif
                            </p>
                        @else
                            <span class="inline-flex min-h-[38px] items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-500">
                                PDF Hasil Pemeriksaan Belum Tersedia
                            </span>
                        @endif
                    </div>
                </div>

                @if ($extraLatestPdfs !== [])
                    <div class="mt-4 border-t border-slate-200 pt-3">
                        <p class="text-xs font-medium text-slate-600">Laporan PDF sebelumnya pada {{ $latestVersion->versionLabel() }}:</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($extraLatestPdfs as $pdfItem)
                                <a
                                    href="{{ $pdfItem['download_url'] }}"
                                    class="inline-flex min-h-[36px] items-center gap-1.5 rounded-lg border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-800 transition hover:border-teal-400 hover:bg-teal-50 hover:text-teal-900"
                                >
                                    <span>{{ $pdfItem['label'] }}</span>
                                    @if ($pdfItem['run_number'] > 1)
                                        <span class="font-normal text-slate-500">&bull; Run #{{ $pdfItem['run_number'] }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>
        @endif

        @if ($allowsRevision)
            <section
                class="sirapi-fade-up sirapi-delay-2 rounded-2xl border border-slate-200/90 bg-white p-5 shadow-xs sm:p-6"
                x-data="{
                    submitting: false,
                    fileName: '',
                    fileSize: '',
                    fileError: '',
                    formatBytes(bytes) {
                        if (bytes < 1024) return bytes + ' B';
                        if (bytes < 1048576) return (bytes / 1024).toFixed(1).replace('.', ',') + ' KB';
                        return (bytes / 1048576).toFixed(2).replace('.', ',') + ' MB';
                    },
                    handleFile(file) {
                        this.fileError = '';
                        if (!file) {
                            this.fileName = '';
                            this.fileSize = '';
                            return;
                        }
                        if (!(file.name || '').toLowerCase().endsWith('.docx')) {
                            this.fileName = '';
                            this.fileSize = '';
                            this.fileError = 'Hanya file .docx yang diterima. Format .doc dan .pdf tidak didukung.';
                            if (this.$refs.revisionInput) this.$refs.revisionInput.value = '';
                            return;
                        }
                        if (file.size > 20 * 1024 * 1024) {
                            this.fileName = '';
                            this.fileSize = '';
                            this.fileError = 'Ukuran file melebihi batas maksimal 20 MB.';
                            if (this.$refs.revisionInput) this.$refs.revisionInput.value = '';
                            return;
                        }
                        this.fileName = file.name;
                        this.fileSize = this.formatBytes(file.size);
                    }
                }"
            >
                <div class="space-y-1">
                    <h2 class="text-base font-semibold text-slate-900">
                        Unggah Revisi Baru (V{{ $nextVersionNumber }})
                    </h2>
                    <p class="text-xs leading-relaxed text-slate-600 sm:text-sm">
                        File revisi akan disimpan sebagai versi baru tanpa menimpa versi sebelumnya dan tetap mengacu pada pedoman <strong>v{{ $submission->juknisVersion?->version_number ?? '-' }}</strong>.
                    </p>
                </div>

                <form
                    method="POST"
                    action="{{ route('submissions.revisions.store', ['token' => $token]) }}"
                    enctype="multipart/form-data"
                    class="mt-4 space-y-4"
                    x-on:submit="if (submitting) { $event.preventDefault(); } else { submitting = true; }"
                >
                    @csrf
                    <input type="hidden" name="submission_key" value="{{ \Illuminate\Support\Str::uuid()->toString() }}">

                    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/70 p-4 sm:p-5">
                        <input
                            id="revision_document"
                            name="document"
                            type="file"
                            required
                            x-ref="revisionInput"
                            accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                            class="block w-full text-sm text-slate-700 file:mr-4 file:min-h-[40px] file:cursor-pointer file:rounded-lg file:border-0 file:bg-teal-700 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-teal-800"
                            x-on:change="handleFile($event.target.files[0] ?? null)"
                        >
                        <p class="mt-2 text-xs text-slate-500">
                            Format wajib <strong>.docx</strong> tanpa kata sandi atau makro &bull; Maksimal <strong>20 MB</strong>.
                        </p>
                        <p x-show="fileName" x-cloak class="mt-2 text-xs font-medium text-emerald-800">
                            Dipilih: <span x-text="fileName"></span> (<span x-text="fileSize"></span>)
                        </p>
                        <p x-show="fileError" x-cloak class="mt-2 text-xs font-medium text-rose-700" x-text="fileError"></p>
                        @error('document')
                            <p class="mt-2 text-xs font-medium text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="submitting"
                            class="sirapi-btn-shimmer inline-flex min-h-[46px] w-full items-center justify-center gap-2 rounded-xl bg-teal-700 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70 sm:w-auto"
                        >
                            <svg x-show="submitting" x-cloak class="h-4 w-4 animate-spin text-white" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4Z"></path>
                            </svg>
                            <span x-text="submitting ? 'Mengunggah Revisi...' : 'Unggah Revisi V{{ $nextVersionNumber }}'">
                                Unggah Revisi V{{ $nextVersionNumber }}
                            </span>
                        </button>
                    </div>
                </form>
            </section>
        @else
            <section class="sirapi-fade-up sirapi-delay-2 rounded-2xl border border-emerald-200 bg-emerald-50 p-5 shadow-xs sm:p-6">
                <div class="flex items-start gap-3">
                    <svg class="mt-0.5 h-6 w-6 shrink-0 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                    </svg>
                    <div class="space-y-1">
                        <h2 class="text-base font-bold text-emerald-950">Pengajuan Disetujui &amp; Dikunci</h2>
                        <p class="text-sm leading-relaxed text-emerald-900">
                            Laporan ini telah disetujui oleh pembimbing
                            @if ($submission->approved_at)
                                pada <strong>{{ $submission->approved_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</strong>.
                            @else
                                sehingga unggahan revisi sudah dikunci.
                            @endif
                            Anda tetap dapat mengunduh riwayat versi DOCX dan PDF hasil pemeriksaan di bawah. Hubungi pembimbing jika perlu membuka kembali revisi.
                        </p>
                    </div>
                </div>
            </section>
        @endif

        <section class="sirapi-fade-up sirapi-delay-3 rounded-2xl border border-slate-200/90 bg-white shadow-xs overflow-hidden">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
                <h2 class="text-base font-semibold text-slate-900">Riwayat Versi Laporan</h2>
                <p class="mt-0.5 text-xs text-slate-600">
                    Setiap unggahan disimpan sebagai versi terpisah dan tidak saling menimpa.
                </p>
            </div>

            @if ($versions->isEmpty())
                <div class="px-5 py-8 text-center text-sm text-slate-600">
                    Belum ada versi dokumen yang tersimpan pada pengajuan ini.
                </div>
            @else
                <div class="divide-y divide-slate-200 md:hidden">
                    @foreach ($versions as $version)
                        @php($versionPdfs = $pdfsByVersion[$version->getKey()] ?? [])
                        <article class="space-y-3 p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-md bg-slate-900 px-2 py-0.5 text-xs font-bold text-white">
                                        {{ $version->versionLabel() }}
                                    </span>
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $version->processing_status->badgeClass() }}">
                                        {{ $version->processing_status->label() }}
                                    </span>
                                </div>
                                <span class="shrink-0 text-xs text-slate-500">{{ $version->formattedFileSize() }}</span>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-slate-900 break-words">{{ $version->source_filename }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ $version->uploaded_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB
                                </p>
                            </div>
                            <div class="flex flex-col gap-2">
                                <a
                                    href="{{ route('submissions.versions.download', ['token' => $token, 'versionNumber' => $version->version_number]) }}"
                                    class="inline-flex min-h-[42px] w-full items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-800 transition hover:bg-slate-50"
                                >
                                    Unduh DOCX {{ $version->versionLabel() }}
                                </a>
                                @forelse ($versionPdfs as $pdfItem)
                                    <a
                                        href="{{ $pdfItem['download_url'] }}"
                                        class="inline-flex min-h-[42px] w-full items-center justify-center rounded-xl bg-teal-700 px-4 py-2 text-xs font-semibold text-white transition hover:bg-teal-800"
                                    >
                                        Unduh {{ $pdfItem['label'] }}
                                    </a>
                                @empty
                                    <span class="inline-flex min-h-[36px] w-full items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3 py-1.5 text-[11px] font-medium text-slate-500">
                                        PDF Belum Tersedia
                                    </span>
                                @endforelse
                            </div>
                        </article>
                    @endforeach
                </div>

                <div class="hidden overflow-x-auto md:block">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-6 py-3">Versi</th>
                                <th scope="col" class="px-6 py-3">Nama File</th>
                                <th scope="col" class="px-6 py-3">Ukuran</th>
                                <th scope="col" class="px-6 py-3">Waktu Unggah</th>
                                <th scope="col" class="px-6 py-3">Status</th>
                                <th scope="col" class="px-6 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($versions as $version)
                                @php($versionPdfs = $pdfsByVersion[$version->getKey()] ?? [])
                                <tr class="hover:bg-slate-50/70">
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <span class="rounded-md bg-slate-900 px-2.5 py-1 text-xs font-bold text-white">
                                            {{ $version->versionLabel() }}
                                        </span>
                                    </td>
                                    <td class="max-w-xs px-6 py-4 font-medium text-slate-900 break-words">
                                        {{ $version->source_filename }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                                        {{ $version->formattedFileSize() }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                                        {{ $version->uploaded_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $version->processing_status->badgeClass() }}">
                                            {{ $version->processing_status->label() }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <a
                                                href="{{ route('submissions.versions.download', ['token' => $token, 'versionNumber' => $version->version_number]) }}"
                                                class="inline-flex items-center whitespace-nowrap rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-800 transition hover:border-teal-400 hover:bg-teal-50 hover:text-teal-900"
                                            >
                                                Unduh DOCX
                                            </a>
                                            @forelse ($versionPdfs as $pdfItem)
                                                <a
                                                    href="{{ $pdfItem['download_url'] }}"
                                                    class="inline-flex items-center whitespace-nowrap rounded-lg bg-teal-700 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-teal-800"
                                                    title="{{ $pdfItem['label'] }}"
                                                >
                                                    Unduh {{ $pdfItem['short_label'] }}
                                                </a>
                                            @empty
                                                <span class="text-xs text-slate-400">PDF belum ada</span>
                                            @endforelse
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="rounded-xl border border-slate-200 bg-white/80 px-4 py-3 text-xs leading-relaxed text-slate-600">
            <strong>Catatan privasi:</strong> Jangan bagikan alamat halaman ini kepada pihak lain. Jika Anda menduga tautan ini bocor, segera hubungi pembimbing PKL.
        </div>
    </div>
</x-layouts.public>