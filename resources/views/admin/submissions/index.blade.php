<x-layouts.admin
    title="Pengajuan Laporan"
    subtitle="Pantau pengajuan siswa, filter status, dan akses riwayat versi laporan PKL"
>
    @php
        $hasActiveFilter = $search !== '' || $statusFilter !== '' || $juknisFilter !== null;
    @endphp

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="max-w-2xl text-sm text-slate-600">
            Seluruh pengajuan yang masuk tanpa akun siswa akan terkunci pada versi juknis aktif saat pertama kali diunggah. Klik baris atau tombol <strong>Detail</strong> untuk memeriksa riwayat versi DOCX dan mengatur status persetujuan.
        </p>
        <a
            href="{{ route('submissions.create') }}"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex w-fit shrink-0 items-center gap-2 rounded-lg border border-teal-200 bg-teal-50 px-3.5 py-2 text-sm font-medium text-teal-800 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
        >
            <span>Buka Form Siswa</span>
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5h5m0 0v5m0-5L10 14M5 9v10a1 1 0 001 1h10" />
            </svg>
        </a>
    </div>

    {{-- Ringkasan angka status --}}
    <section aria-label="Ringkasan status pengajuan" class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <a
            href="{{ route('admin.submissions.index') }}"
            class="rounded-xl border {{ $statusFilter === '' ? 'border-teal-400 bg-teal-50/50' : 'border-slate-200 bg-white hover:border-slate-300' }} p-4 transition"
        >
            <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Total Pengajuan</p>
            <p class="mt-1.5 text-2xl font-semibold text-slate-900">{{ $statusCounts['total'] }}</p>
        </a>

        <a
            href="{{ route('admin.submissions.index', ['status' => \App\Enums\SubmissionStatus::Active->value]) }}"
            class="rounded-xl border {{ $statusFilter === \App\Enums\SubmissionStatus::Active->value ? 'border-teal-400 bg-teal-50/50' : 'border-slate-200 bg-white hover:border-slate-300' }} p-4 transition"
        >
            <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Aktif</p>
            <p class="mt-1.5 text-2xl font-semibold text-teal-800">{{ $statusCounts['active'] }}</p>
        </a>

        <a
            href="{{ route('admin.submissions.index', ['status' => \App\Enums\SubmissionStatus::Reopened->value]) }}"
            class="rounded-xl border {{ $statusFilter === \App\Enums\SubmissionStatus::Reopened->value ? 'border-amber-400 bg-amber-50/60' : 'border-slate-200 bg-white hover:border-slate-300' }} p-4 transition"
        >
            <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Dibuka Kembali</p>
            <p class="mt-1.5 text-2xl font-semibold text-amber-800">{{ $statusCounts['reopened'] }}</p>
        </a>

        <a
            href="{{ route('admin.submissions.index', ['status' => \App\Enums\SubmissionStatus::Approved->value]) }}"
            class="rounded-xl border {{ $statusFilter === \App\Enums\SubmissionStatus::Approved->value ? 'border-emerald-400 bg-emerald-50/60' : 'border-slate-200 bg-white hover:border-slate-300' }} p-4 transition"
        >
            <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Disetujui</p>
            <p class="mt-1.5 text-2xl font-semibold text-emerald-800">{{ $statusCounts['approved'] }}</p>
        </a>
    </section>

    {{-- Pencarian dan filter --}}
    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-4 sm:p-5" aria-label="Filter pengajuan">
        <form method="GET" action="{{ route('admin.submissions.index') }}" class="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end">
            <div class="md:col-span-5">
                <label for="filter-q" class="block text-xs font-semibold uppercase tracking-wide text-slate-600">
                    Cari Pengajuan
                </label>
                <input
                    id="filter-q"
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    maxlength="100"
                    placeholder="No. referensi, nama siswa, kelas, NIS, atau tempat PKL..."
                    class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
            </div>

            <div class="md:col-span-3">
                <label for="filter-status" class="block text-xs font-semibold uppercase tracking-wide text-slate-600">
                    Status Pengajuan
                </label>
                <select
                    id="filter-status"
                    name="status"
                    class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
                    <option value="">Semua Status</option>
                    @foreach ($statuses as $statusOption)
                        <option value="{{ $statusOption->value }}" @selected($statusFilter === $statusOption->value)>
                            {{ $statusOption->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="filter-juknis" class="block text-xs font-semibold uppercase tracking-wide text-slate-600">
                    Versi Juknis
                </label>
                <select
                    id="filter-juknis"
                    name="juknis"
                    class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
                    <option value="">Semua Versi</option>
                    @foreach ($juknisVersions as $jv)
                        <option value="{{ $jv->id }}" @selected($juknisFilter === $jv->id)>
                            Versi {{ $jv->version_number }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2 md:col-span-2">
                <button
                    type="submit"
                    class="inline-flex flex-1 items-center justify-center rounded-lg bg-teal-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                >
                    Terapkan
                </button>
                @if ($hasActiveFilter)
                    <a
                        href="{{ route('admin.submissions.index') }}"
                        class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </section>

    {{-- Daftar pengajuan --}}
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="Daftar pengajuan siswa">
        @if ($submissions->isEmpty())
            <div class="px-6 py-12 text-center">
                <p class="text-base font-semibold text-slate-800">
                    {{ $hasActiveFilter ? 'Tidak ada pengajuan yang cocok dengan filter.' : 'Belum ada pengajuan laporan siswa.' }}
                </p>
                <p class="mt-1.5 text-sm text-slate-600">
                    @if ($hasActiveFilter)
                        Coba ubah kata kunci pencarian atau tekan tombol Reset untuk melihat seluruh pengajuan.
                    @else
                        Bagikan halaman form pengajuan kepada siswa agar mereka dapat mengirim dokumen laporan PKL dalam format <code>.docx</code>.
                    @endif
                </p>
                @if ($hasActiveFilter)
                    <a
                        href="{{ route('admin.submissions.index') }}"
                        class="mt-4 inline-flex items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Tampilkan Semua Pengajuan
                    </a>
                @else
                    <a
                        href="{{ route('submissions.create') }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-4 inline-flex items-center rounded-lg bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800"
                    >
                        Buka Form Pengajuan Siswa
                    </a>
                @endif
            </div>
        @else
            {{-- Tampilan kartu mobile --}}
            <ul class="divide-y divide-slate-200 md:hidden">
                @foreach ($submissions as $submission)
                    @php
                        $latest = $submission->latestReportVersion;
                    @endphp
                    <li class="p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-mono text-xs font-semibold text-teal-800">{{ $submission->reference_number }}</p>
                                <p class="mt-0.5 truncate text-sm font-semibold text-slate-900">{{ $submission->student_name }}</p>
                                <p class="text-xs text-slate-600">{{ $submission->class_name }} &middot; NIS {{ $submission->nis }}</p>
                            </div>
                            <span class="inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $submission->status->badgeClass() }}">
                                {{ $submission->status->label() }}
                            </span>
                        </div>

                        <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-xs text-slate-600">
                            <div class="col-span-2">
                                <dt class="font-medium text-slate-500">Tempat PKL</dt>
                                <dd class="text-slate-800">{{ $submission->internship_place }}</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-500">Acuan Juknis</dt>
                                <dd class="text-slate-800">Versi {{ $submission->juknisVersion?->version_number ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-slate-500">Versi Dokumen</dt>
                                <dd class="text-slate-800">
                                    @if ($latest)
                                        <span class="font-semibold">{{ $latest->versionLabel() }}</span>
                                        <span class="text-slate-500">({{ $submission->report_versions_count }} total)</span>
                                    @else
                                        &mdash;
                                    @endif
                                </dd>
                            </div>
                            <div class="col-span-2">
                                <dt class="font-medium text-slate-500">Pembaruan Terakhir</dt>
                                <dd class="text-slate-800">
                                    {{ $submission->updated_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB
                                </dd>
                            </div>
                        </dl>

                        <a
                            href="{{ route('admin.submissions.show', $submission) }}"
                            class="mt-3 inline-flex w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                        >
                            Lihat Detail
                        </a>
                    </li>
                @endforeach
            </ul>

            {{-- Tampilan tabel desktop --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th scope="col" class="px-5 py-3.5">Referensi &amp; Siswa</th>
                            <th scope="col" class="px-4 py-3.5">Kelas / NIS</th>
                            <th scope="col" class="px-4 py-3.5">Tempat PKL</th>
                            <th scope="col" class="px-4 py-3.5">Juknis</th>
                            <th scope="col" class="px-4 py-3.5">Versi Terbaru</th>
                            <th scope="col" class="px-4 py-3.5">Status</th>
                            <th scope="col" class="px-4 py-3.5">Pembaruan</th>
                            <th scope="col" class="px-5 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($submissions as $submission)
                            @php
                                $latest = $submission->latestReportVersion;
                            @endphp
                            <tr class="hover:bg-slate-50/80">
                                <td class="px-5 py-3.5">
                                    <p class="font-mono text-xs font-semibold text-teal-800">{{ $submission->reference_number }}</p>
                                    <p class="mt-0.5 font-medium text-slate-900">{{ $submission->student_name }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-slate-700">
                                    <p>{{ $submission->class_name }}</p>
                                    <p class="text-xs text-slate-500">NIS: {{ $submission->nis }}</p>
                                </td>
                                <td class="max-w-xs px-4 py-3.5 text-slate-700">
                                    <p class="line-clamp-2">{{ $submission->internship_place }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-slate-700">
                                    <p class="font-medium">v{{ $submission->juknisVersion?->version_number ?? '-' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5">
                                    @if ($latest)
                                        <div class="flex flex-col gap-1">
                                            <span class="text-xs font-semibold text-slate-900">
                                                {{ $latest->versionLabel() }}
                                                <span class="font-normal text-slate-500">({{ $submission->report_versions_count }} versi)</span>
                                            </span>
                                            <span class="inline-flex w-fit items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $latest->processing_status->badgeClass() }}">
                                                {{ $latest->processing_status->label() }}
                                            </span>
                                        </div>
                                    @else
                                        <span class="text-xs text-slate-400">&mdash;</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $submission->status->badgeClass() }}">
                                        {{ $submission->status->label() }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-600">
                                    {{ $submission->updated_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-' }} WIB
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                    <a
                                        href="{{ route('admin.submissions.show', $submission) }}"
                                        class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-800 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                    >
                                        Detail
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($submissions->hasPages())
                <div class="border-t border-slate-200 px-4 py-3 sm:px-5">
                    {{ $submissions->links() }}
                </div>
            @endif
        @endif
    </section>
</x-layouts.admin>