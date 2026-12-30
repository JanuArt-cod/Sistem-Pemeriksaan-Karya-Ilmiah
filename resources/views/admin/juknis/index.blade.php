<x-layouts.admin
    title="Juknis & Aturan"
    subtitle="Kelola dokumen pedoman sumber, versi juknis, dan daftar aturan pemeriksaan"
>
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="max-w-2xl text-sm text-slate-600">
            Satu versi juknis aktif menjadi acuan untuk pengajuan laporan baru. Versi yang sudah diaktifkan atau diarsipkan otomatis terkunci demi konsistensi riwayat pemeriksaan.
        </p>
        <a
            href="{{ route('admin.juknis.create') }}"
            class="inline-flex shrink-0 items-center justify-center rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
        >
            + Tambah Versi Draft
        </a>
    </div>

    {{-- Ringkasan Versi Aktif --}}
    @if ($activeVersion)
        <section class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50/70 p-5" aria-labelledby="active-version-heading">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-900 ring-1 ring-inset ring-emerald-300">
                            Versi Aktif
                        </span>
                        <span class="text-xs font-medium text-emerald-800">
                            v{{ $activeVersion->version_number }}
                        </span>
                    </div>
                    <h2 id="active-version-heading" class="mt-2 truncate text-base font-semibold text-slate-900">
                        {{ $activeVersion->title }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-700">
                        {{ $activeVersion->enabled_rules_count }} aturan aktif dari {{ $activeVersion->rules_count }} total aturan
                        @if ($activeVersion->published_at)
                            &middot; Diaktifkan {{ $activeVersion->published_at->format('d/m/Y H:i') }} WIB
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a
                        href="{{ route('admin.juknis.document', $activeVersion) }}"
                        class="inline-flex items-center justify-center rounded-lg border border-emerald-300 bg-white px-3.5 py-2 text-sm font-medium text-emerald-900 hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                    >
                        Unduh Dokumen
                    </a>
                    <a
                        href="{{ route('admin.juknis.show', $activeVersion) }}"
                        class="inline-flex items-center justify-center rounded-lg bg-emerald-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                    >
                        Lihat Detail &amp; Aturan
                    </a>
                </div>
            </div>
        </section>
    @else
        <section class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-5" aria-labelledby="no-active-heading">
            <h2 id="no-active-heading" class="text-sm font-semibold text-amber-950">
                Belum ada versi juknis yang aktif
            </h2>
            <p class="mt-1 text-sm text-amber-900">
                Unggah dokumen pedoman sebagai draft, tambahkan minimal satu aturan pemeriksaan yang aktif, lalu aktifkan versi tersebut agar siap dipakai sebagai acuan pemeriksaan.
            </p>
        </section>
    @endif

    {{-- Daftar Versi Juknis --}}
    <section class="rounded-xl border border-slate-200 bg-white" aria-labelledby="daftar-versi-heading">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 id="daftar-versi-heading" class="text-base font-semibold text-slate-900">
                Daftar Versi Juknis
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Total tersimpan: {{ $versions->count() }} versi.
            </p>
        </div>

        @if ($versions->isEmpty())
            <div class="px-5 py-12 text-center">
                <p class="text-sm font-medium text-slate-900">Belum ada dokumen juknis yang diunggah.</p>
                <p class="mt-1 text-sm text-slate-600">
                    Mulai dengan mengunggah file pedoman resmi sekolah berformat PDF atau DOCX (maksimal 20 MB).
                </p>
                <a
                    href="{{ route('admin.juknis.create') }}"
                    class="mt-4 inline-flex items-center justify-center rounded-lg bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                >
                    Unggah Pedoman Pertama
                </a>
            </div>
        @else
            {{-- Tampilan Tabel (Desktop & Tablet) --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th scope="col" class="px-5 py-3">Versi &amp; Judul</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3">Dokumen Sumber</th>
                            <th scope="col" class="px-4 py-3">Aturan</th>
                            <th scope="col" class="px-4 py-3">Diperbarui</th>
                            <th scope="col" class="px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($versions as $version)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-4">
                                    <a
                                        href="{{ route('admin.juknis.show', $version) }}"
                                        class="font-semibold text-slate-900 hover:text-teal-700"
                                    >
                                        {{ $version->version_number }}
                                    </a>
                                    <p class="mt-0.5 text-sm text-slate-700">{{ $version->title }}</p>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $version->status->badgeClass() }}">
                                        {{ $version->status->label() }}
                                    </span>
                                </td>
                                <td class="px-4 py-4">
                                    <p class="max-w-xs truncate text-sm text-slate-800" title="{{ $version->source_filename }}">
                                        {{ $version->source_filename }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $version->formattedFileSize() }}
                                    </p>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-sm text-slate-700">
                                    <span class="font-medium text-slate-900">{{ $version->enabled_rules_count }}</span> aktif
                                    <span class="text-slate-400">/ {{ $version->rules_count }} total</span>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-xs text-slate-600">
                                    {{ $version->updated_at?->format('d/m/Y H:i') }} WIB
                                </td>
                                <td class="px-5 py-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-2">
                                        <a
                                            href="{{ route('admin.juknis.show', $version) }}"
                                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                        >
                                            Detail
                                        </a>
                                        @if ($version->isEditable())
                                            <a
                                                href="{{ route('admin.juknis.edit', $version) }}"
                                                class="rounded-lg border border-teal-300 bg-teal-50 px-3 py-1.5 text-xs font-medium text-teal-800 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                            >
                                                Edit
                                            </a>
                                        @endif
                                        <a
                                            href="{{ route('admin.juknis.document', $version) }}"
                                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                        >
                                            Unduh
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Tampilan Kartu (Mobile) --}}
            <ul class="divide-y divide-slate-200 md:hidden">
                @foreach ($versions as $version)
                    <li class="p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-900">
                                    {{ $version->version_number }}
                                </p>
                                <p class="mt-0.5 text-sm text-slate-700">{{ $version->title }}</p>
                            </div>
                            <span class="shrink-0 inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $version->status->badgeClass() }}">
                                {{ $version->status->label() }}
                            </span>
                        </div>

                        <dl class="mt-3 space-y-1 text-xs text-slate-600">
                            <div class="flex justify-between gap-3">
                                <dt>Dokumen:</dt>
                                <dd class="truncate font-medium text-slate-800">{{ $version->source_filename }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt>Ukuran:</dt>
                                <dd>{{ $version->formattedFileSize() }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt>Aturan:</dt>
                                <dd>{{ $version->enabled_rules_count }} aktif / {{ $version->rules_count }} total</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt>Diperbarui:</dt>
                                <dd>{{ $version->updated_at?->format('d/m/Y H:i') }} WIB</dd>
                            </div>
                        </dl>

                        <div class="mt-4 flex flex-wrap gap-2">
                            <a
                                href="{{ route('admin.juknis.show', $version) }}"
                                class="flex-1 rounded-lg bg-teal-700 px-3 py-2 text-center text-xs font-medium text-white hover:bg-teal-800"
                            >
                                Detail
                            </a>
                            @if ($version->isEditable())
                                <a
                                    href="{{ route('admin.juknis.edit', $version) }}"
                                    class="rounded-lg border border-teal-300 bg-teal-50 px-3 py-2 text-xs font-medium text-teal-800 hover:bg-teal-100"
                                >
                                    Edit
                                </a>
                            @endif
                            <a
                                href="{{ route('admin.juknis.document', $version) }}"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            >
                                Unduh
                            </a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.admin>