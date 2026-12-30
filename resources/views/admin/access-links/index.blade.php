<x-layouts.admin
    title="Tautan Privat"
    subtitle="Cari pengajuan siswa dan terbitkan ulang tautan/token privat agar tidak terjadi double unggahan"
>
    <div
        x-data="{
            regenerateModalOpen: false,
            submitting: false,
            modalAction: '',
            modalReference: '',
            modalStudent: '',
            modalClass: '',
            modalVersions: '0',
            openRegenerateModal(data) {
                this.modalAction = data.action || '';
                this.modalReference = data.reference || '';
                this.modalStudent = data.student || '';
                this.modalClass = data.class || '';
                this.modalVersions = data.versions || '0';
                this.submitting = false;
                this.regenerateModalOpen = true;
            },
        }"
        @keydown.escape.window="regenerateModalOpen = false"
    >
        {{-- Banner token baru (muncul satu kali setelah regenerate) --}}
        @includeWhen(
            is_array(session('issued_access_link')),
            'admin.access-links.partials.issued-banner',
            ['issued' => session('issued_access_link')]
        )

        {{-- Penjelasan keamanan singkat --}}
        <section class="mb-6 rounded-xl border border-amber-200 bg-amber-50/90 px-4 py-3.5 text-sm text-amber-950">
            <p class="font-semibold">Kebijakan Keamanan Token Privat</p>
            <p class="mt-1 text-xs leading-relaxed text-amber-900">
                Aplikasi hanya menyimpan hash kriptografis token di database sehingga <strong>tautan lama tidak dapat dilihat kembali</strong>.
                Jika siswa lupa tautan, pastikan pengajuan sudah tercatat di daftar ini (periksa nama, NIS, kelas, dan jumlah versi), lalu tekan
                <strong>Terbitkan Ulang</strong> agar siswa melanjutkan revisi pada pengajuan yang sama tanpa mengunggah ulang sebagai pengajuan baru.
            </p>
        </section>

        {{-- Ringkasan angka singkat --}}
        <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total Pengajuan</p>
                <p class="mt-1 text-2xl font-bold text-slate-900">{{ $statusCounts['total'] }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Aktif</p>
                <p class="mt-1 text-2xl font-bold text-teal-800">{{ $statusCounts['active'] }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Dibuka Kembali</p>
                <p class="mt-1 text-2xl font-bold text-sky-800">{{ $statusCounts['reopened'] }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Disetujui</p>
                <p class="mt-1 text-2xl font-bold text-emerald-800">{{ $statusCounts['approved'] }}</p>
            </div>
        </div>

        {{-- Form pencarian & filter status --}}
        <section class="mb-6 rounded-xl border border-slate-200 bg-white p-4 sm:p-5" aria-label="Pencarian pengajuan">
            <form method="GET" action="{{ route('admin.access-links.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="min-w-0 flex-1">
                    <label for="search-access-link" class="block text-xs font-semibold uppercase tracking-wide text-slate-600">
                        Cari Pengajuan Siswa
                    </label>
                    <input
                        id="search-access-link"
                        name="q"
                        type="search"
                        value="{{ $search }}"
                        maxlength="100"
                        placeholder="Nama siswa, NIS, kelas, tempat PKL, no. referensi, atau WhatsApp..."
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >
                </div>

                <div class="sm:w-52">
                    <label for="filter-status-access-link" class="block text-xs font-semibold uppercase tracking-wide text-slate-600">
                        Status Pengajuan
                    </label>
                    <select
                        id="filter-status-access-link"
                        name="status"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >
                        <option value="">Semua Status</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected($statusFilter === $status->value)>
                                {{ $status->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="inline-flex flex-1 items-center justify-center rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 sm:flex-none"
                    >
                        Cari
                    </button>
                    @if ($search !== '' || $statusFilter !== '')
                        <a
                            href="{{ route('admin.access-links.index') }}"
                            class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        >
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Daftar pengajuan --}}
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            @if ($submissions->isEmpty())
                <div class="px-6 py-12 text-center">
                    <p class="text-sm font-semibold text-slate-900">Tidak ada pengajuan yang cocok</p>
                    <p class="mt-1 text-xs text-slate-600">
                        @if ($search !== '' || $statusFilter !== '')
                            Coba ubah kata kunci pencarian atau reset filter status.
                        @else
                            Belum ada pengajuan laporan siswa yang masuk ke SIRAPI.
                        @endif
                    </p>
                </div>
            @else
                {{-- Tabel desktop --}}
                <div class="hidden overflow-x-auto lg:block">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-5 py-3">Referensi &amp; Status</th>
                                <th scope="col" class="px-4 py-3">Identitas Siswa</th>
                                <th scope="col" class="px-4 py-3">Versi &amp; Pemeriksaan Terakhir</th>
                                <th scope="col" class="px-4 py-3">Diperbarui</th>
                                <th scope="col" class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($submissions as $submission)
                                @php
                                    $latest = $submission->latestReportVersion;
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-4 align-top whitespace-nowrap">
                                        <p class="font-mono text-xs font-semibold text-teal-800">
                                            {{ $submission->reference_number }}
                                        </p>
                                        <span class="mt-1.5 inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $submission->status->badgeClass() }}">
                                            {{ $submission->status->label() }}
                                        </span>
                                        <p class="mt-1 text-[11px] text-slate-500">
                                            Juknis {{ $submission->juknisVersion?->version_number ?? '—' }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-4 align-top">
                                        <p class="font-semibold text-slate-900">{{ $submission->student_name }}</p>
                                        <p class="mt-0.5 text-xs text-slate-600">
                                            {{ $submission->class_name }} &middot; NIS <span class="font-mono">{{ $submission->nis }}</span>
                                        </p>
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            {{ $submission->internship_place }} &middot; WA <span class="font-mono">{{ $submission->whatsapp }}</span>
                                        </p>
                                    </td>
                                    <td class="px-4 py-4 align-top whitespace-nowrap">
                                        <p class="text-xs font-semibold text-slate-900">
                                            {{ $submission->report_versions_count }} versi tersimpan
                                            @if ($latest)
                                                <span class="font-normal text-slate-500">({{ $latest->versionLabel() }})</span>
                                            @endif
                                        </p>
                                        @if ($latest?->processing_status)
                                            <span class="mt-1.5 inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $latest->processing_status->badgeClass() }}">
                                                {{ $latest->processing_status->label() }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 align-top whitespace-nowrap text-xs text-slate-600">
                                        {{ $submission->updated_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '—' }} WIB
                                    </td>
                                    <td class="px-5 py-4 align-top text-right whitespace-nowrap">
                                        <div class="inline-flex items-center justify-end gap-2">
                                            <a
                                                href="{{ route('admin.submissions.show', $submission) }}"
                                                class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                            >
                                                Detail
                                            </a>
                                            @if ($submission->isDeleting())
                                                <span
                                                    class="inline-flex items-center rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-medium text-rose-700"
                                                    title="Tautan tidak dapat diterbitkan ulang untuk pengajuan yang sedang dihapus."
                                                >
                                                    Sedang Dihapus
                                                </span>
                                            @else
                                                <button
                                                    type="button"
                                                    data-action="{{ route('admin.access-links.regenerate', $submission) }}"
                                                    data-reference="{{ $submission->reference_number }}"
                                                    data-student="{{ $submission->student_name }}"
                                                    data-class="{{ $submission->class_name }}"
                                                    data-versions="{{ $submission->report_versions_count }}"
                                                    @click="openRegenerateModal($el.dataset)"
                                                    class="inline-flex items-center rounded-lg bg-teal-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                                >
                                                    Terbitkan Ulang
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Kartu mobile/tablet --}}
                <div class="divide-y divide-slate-200 lg:hidden">
                    @foreach ($submissions as $submission)
                        @php
                            $latest = $submission->latestReportVersion;
                        @endphp
                        <div class="space-y-3 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="font-mono text-xs font-semibold text-teal-800">
                                        {{ $submission->reference_number }}
                                    </p>
                                    <p class="mt-0.5 text-sm font-semibold text-slate-900">
                                        {{ $submission->student_name }}
                                    </p>
                                </div>
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $submission->status->badgeClass() }}">
                                    {{ $submission->status->label() }}
                                </span>
                            </div>

                            <div class="space-y-1 text-xs text-slate-600">
                                <p>{{ $submission->class_name }} &middot; NIS <span class="font-mono">{{ $submission->nis }}</span></p>
                                <p>{{ $submission->internship_place }} &middot; WA <span class="font-mono">{{ $submission->whatsapp }}</span></p>
                                <p class="font-medium text-slate-800">
                                    {{ $submission->report_versions_count }} versi tersimpan
                                    @if ($latest)
                                        ({{ $latest->versionLabel() }} &middot; {{ $latest->processing_status->label() }})
                                    @endif
                                </p>
                                <p class="text-slate-500">
                                    Diperbarui {{ $submission->updated_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '—' }} WIB
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <a
                                    href="{{ route('admin.submissions.show', $submission) }}"
                                    class="inline-flex flex-1 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    Detail
                                </a>
                                @if ($submission->isDeleting())
                                    <span class="inline-flex flex-1 items-center justify-center rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700">
                                        Sedang Dihapus
                                    </span>
                                @else
                                    <button
                                        type="button"
                                        data-action="{{ route('admin.access-links.regenerate', $submission) }}"
                                        data-reference="{{ $submission->reference_number }}"
                                        data-student="{{ $submission->student_name }}"
                                        data-class="{{ $submission->class_name }}"
                                        data-versions="{{ $submission->report_versions_count }}"
                                        @click="openRegenerateModal($el.dataset)"
                                        class="inline-flex flex-1 items-center justify-center rounded-lg bg-teal-700 px-3 py-2 text-xs font-semibold text-white hover:bg-teal-800"
                                    >
                                        Terbitkan Ulang
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($submissions->hasPages())
                    <div class="border-t border-slate-200 bg-slate-50/70 px-4 py-3 sm:px-5">
                        {{ $submissions->links() }}
                    </div>
                @endif
            @endif
        </section>

        {{-- Modal konfirmasi penerbitan ulang --}}
        <div
            x-show="regenerateModalOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="regenerate-link-modal-title"
            @click.self="regenerateModalOpen = false"
        >
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                <h2 id="regenerate-link-modal-title" class="text-base font-semibold text-slate-900">
                    Terbitkan Ulang Tautan Privat?
                </h2>
                <p class="mt-2 text-sm text-slate-600">
                    Anda akan menerbitkan tautan baru untuk:
                </p>
                <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-800">
                    <p class="font-mono font-semibold text-teal-800" x-text="modalReference"></p>
                    <p class="mt-0.5 font-semibold" x-text="modalStudent"></p>
                    <p class="text-slate-600">
                        <span x-text="modalClass"></span> &middot; <span x-text="modalVersions"></span> versi tersimpan
                    </p>
                </div>
                <p class="mt-3 text-xs leading-relaxed text-amber-900">
                    <strong>Perhatian:</strong> tautan privat lama akan <strong>langsung hangus</strong> dan tidak dapat digunakan lagi.
                    Token baru hanya ditampilkan <strong>satu kali</strong> setelah konfirmasi ini — pastikan identitas siswa sudah sesuai.
                </p>

                <form
                    method="POST"
                    :action="modalAction"
                    class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                    @submit="submitting = true"
                >
                    @csrf
                    <input type="hidden" name="redirect_to" value="index">
                    <input type="hidden" name="q" value="{{ $search }}">
                    <input type="hidden" name="status" value="{{ $statusFilter }}">
                    <input type="hidden" name="page" value="{{ $submissions->currentPage() }}">

                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        @click="regenerateModalOpen = false"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="w-full rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 disabled:cursor-not-allowed disabled:opacity-70 sm:w-auto"
                    >
                        <span x-show="!submitting">Ya, Terbitkan Tautan Baru</span>
                        <span x-show="submitting" x-cloak>Menerbitkan…</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.admin>