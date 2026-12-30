@php
    $filterQueryBase = array_filter([
        'class_name' => $filters['class_name'] !== '' ? $filters['class_name'] : null,
        'juknis_version_id' => $filters['juknis_version_id'],
        'date_from' => $filters['date_from'],
        'date_to' => $filters['date_to'],
    ], static fn ($value): bool => $value !== null && $value !== '');

    $snapshotUrl = route('admin.analytics.index', array_merge($filterQueryBase, ['mode' => 'snapshot']));
    $historicalUrl = route('admin.analytics.index', array_merge($filterQueryBase, ['mode' => 'historical']));

    $groupBarClasses = [
        'language' => 'bg-amber-500',
        'format' => 'bg-teal-600',
        'structure_content' => 'bg-sky-600',
    ];

    $confirmedTotal = max(0, (int) ($snapshot['confirmed_total'] ?? 0));
    $aiSnapshotTotal = max(0, (int) ($snapshot['ai_total'] ?? 0));
    $maxSectionTotal = collect($snapshot['by_section'] ?? [])->max('total') ?: 1;
    $maxCategoryTotal = collect($snapshot['by_category'] ?? [])->max('total') ?: 1;

    $severityTones = $snapshot['severity_tones'] ?? ['red' => 0, 'yellow' => 0, 'neutral' => 0];
    $severitySum = max(1, (int) $severityTones['red'] + (int) $severityTones['yellow'] + (int) $severityTones['neutral']);

    $historySeries = $history['series'] ?? [];
    $maxHistoryAvgConfirmed = max(1.0, (float) (collect($historySeries)->max('avg_confirmed') ?: 1.0));
    $maxHistoryAvgAi = max(1.0, (float) (collect($historySeries)->max('avg_ai') ?: 1.0));
    $maxHistoryTotal = max(1, (int) (collect($historySeries)->max('confirmed_total') ?: 1));
@endphp

<x-layouts.admin
    title="Statistik & Analitik"
    subtitle="Pemantauan temuan terkonfirmasi, indikasi AI terpisah, dan tren revisi lintas versi"
>
    {{-- Filter & rentang periode --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs" aria-labelledby="analytics-filter-heading">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 id="analytics-filter-heading" class="text-sm font-semibold text-slate-900">Filter Analitik</h2>
                <p class="mt-0.5 text-xs text-slate-600">
                    Periode aktif: <span class="font-medium text-slate-800">{{ $periodLabel }}</span>
                    @if ($filters['class_name'] !== '')
                        &middot; Kelas <span class="font-medium text-slate-800">{{ $filters['class_name'] }}</span>
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('admin.submissions.index') }}"
                    class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                >
                    Lihat Pengajuan
                </a>
                @if ($hasActiveFilters)
                    <a
                        href="{{ route('admin.analytics.index', ['mode' => $mode]) }}"
                        class="inline-flex items-center rounded-lg border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                    >
                        Reset Filter
                    </a>
                @endif
            </div>
        </div>

        <form method="GET" action="{{ route('admin.analytics.index') }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <input type="hidden" name="mode" value="{{ $mode }}">

            <div>
                <label for="filter-class" class="block text-xs font-medium text-slate-700">Kelas</label>
                <select
                    id="filter-class"
                    name="class_name"
                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
                    <option value="">Semua kelas</option>
                    @foreach ($filterOptions['classes'] as $className)
                        <option value="{{ $className }}" @selected($filters['class_name'] === $className)>
                            {{ $className }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="filter-juknis" class="block text-xs font-medium text-slate-700">Versi Juknis</label>
                <select
                    id="filter-juknis"
                    name="juknis_version_id"
                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
                    <option value="">Semua versi</option>
                    @foreach ($filterOptions['juknis_versions'] as $jv)
                        <option value="{{ $jv->id }}" @selected($filters['juknis_version_id'] === $jv->id)>
                            {{ $jv->version_number }} — {{ $jv->title }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="filter-date-from" class="block text-xs font-medium text-slate-700">Dari Tanggal</label>
                <input
                    id="filter-date-from"
                    type="date"
                    name="date_from"
                    value="{{ $filters['date_from'] ?? '' }}"
                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
            </div>

            <div>
                <label for="filter-date-to" class="block text-xs font-medium text-slate-700">Sampai Tanggal</label>
                <input
                    id="filter-date-to"
                    type="date"
                    name="date_to"
                    value="{{ $filters['date_to'] ?? '' }}"
                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
            </div>

            <div class="flex items-end">
                <button
                    type="submit"
                    class="w-full rounded-lg bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-1"
                >
                    Terapkan Filter
                </button>
            </div>
        </form>
    </section>

    {{-- Ringkasan KPI dalam cakupan filter --}}
    <section class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6" aria-label="Ringkasan status pengajuan">
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-medium text-slate-600">Total Pengajuan</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($kpis['total'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-medium text-slate-600">Laporan Baru</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-800">{{ number_format($kpis['new_reports'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4">
            <p class="text-xs font-medium text-amber-900">Diproses</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-amber-950">{{ number_format($kpis['processing'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-4">
            <p class="text-xs font-medium text-sky-900">Siap Ditinjau</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-sky-950">{{ number_format($kpis['needs_revision'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-4">
            <p class="text-xs font-medium text-rose-900">Gagal Proses</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-rose-950">{{ number_format($kpis['failed'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4">
            <p class="text-xs font-medium text-emerald-900">Disetujui</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-950">{{ number_format($kpis['approved'], 0, ',', '.') }}</p>
        </div>
    </section>

    {{-- Pengalih mode tampilan --}}
    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <nav class="inline-flex rounded-xl border border-slate-200 bg-white p-1 shadow-xs" aria-label="Mode tampilan analitik">
            <a
                href="{{ $snapshotUrl }}"
                class="rounded-lg px-4 py-2 text-xs font-semibold transition sm:text-sm {{ $mode === 'snapshot' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
                @if ($mode === 'snapshot') aria-current="page" @endif
            >
                Kondisi Terkini (Snapshot)
            </a>
            <a
                href="{{ $historicalUrl }}"
                class="rounded-lg px-4 py-2 text-xs font-semibold transition sm:text-sm {{ $mode === 'historical' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
                @if ($mode === 'historical') aria-current="page" @endif
            >
                Perkembangan Lintas Versi
            </a>
        </nav>

        <p class="text-xs text-slate-600">
            @if ($mode === 'snapshot')
                Sampel: <span class="font-medium text-slate-900">{{ number_format($snapshot['sample']['versions_with_completed_run'], 0, ',', '.') }}</span>
                dari {{ number_format($snapshot['sample']['submissions_in_scope'], 0, ',', '.') }} pengajuan sudah memiliki pemeriksaan selesai pada versi terbaru.
            @else
                Sampel: <span class="font-medium text-slate-900">{{ number_format($history['versions_counted'], 0, ',', '.') }}</span>
                versi selesai dari {{ number_format($history['submissions_in_scope'], 0, ',', '.') }} pengajuan (maks. satu run selesai terakhir per versi).
            @endif
        </p>
    </div>

    @if ($mode === 'snapshot')
        {{-- MODE SNAPSHOT --}}
        @if ($snapshot['sample']['versions_with_completed_run'] === 0)
            <section class="mt-4 rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <h2 class="text-base font-semibold text-slate-900">Belum Ada Data Pemeriksaan Selesai</h2>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-600">
                    Tidak ada versi laporan terbaru yang telah selesai diperiksa pada cakupan filter saat ini.
                </p>
            </section>
        @else
            <div class="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-3">
                {{-- Distribusi kelompok temuan terkonfirmasi --}}
                <section class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-2" aria-labelledby="snapshot-group-heading">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <h2 id="snapshot-group-heading" class="text-sm font-semibold text-slate-900">
                                Temuan Terkonfirmasi (Versi Terbaru)
                            </h2>
                            <p class="mt-0.5 text-xs text-slate-600">
                                Tidak mencakup catatan indikasi AI.
                            </p>
                        </div>
                        <p class="text-2xl font-semibold tabular-nums text-slate-900">
                            {{ number_format($confirmedTotal, 0, ',', '.') }}
                            <span class="text-xs font-normal text-slate-500">temuan</span>
                        </p>
                    </div>

                    <div class="mt-5 space-y-4">
                        @foreach ($snapshot['groups'] as $group)
                            @php
                                $pct = $confirmedTotal > 0 ? round(($group['total'] / $confirmedTotal) * 100, 1) : 0;
                                $barClass = $groupBarClasses[$group['key']] ?? 'bg-slate-600';
                            @endphp
                            <div>
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-medium text-slate-800">{{ $group['label'] }}</span>
                                    <span class="tabular-nums text-slate-600">
                                        <span class="font-semibold text-slate-900">{{ number_format($group['total'], 0, ',', '.') }}</span>
                                        ({{ number_format($pct, 1, ',', '.') }}%)
                                    </span>
                                </div>
                                <div class="mt-1.5 h-3 w-full overflow-hidden rounded-full bg-slate-100">
                                    <div
                                        class="h-full rounded-full {{ $barClass }}"
                                        style="width: {{ min(100, max(0, $pct)) }}%"
                                    ></div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Komposisi tingkat prioritas / highlight PDF --}}
                    <div class="mt-6 border-t border-slate-100 pt-5">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-600">Sebaran Prioritas Pemeriksaan</h3>
                        <div class="mt-3 flex h-3 w-full overflow-hidden rounded-full bg-slate-100" role="img" aria-label="Sebaran prioritas temuan terkonfirmasi">
                            @if ($severityTones['red'] > 0)
                                <div
                                    class="h-full bg-rose-600"
                                    style="width: {{ ($severityTones['red'] / $severitySum) * 100 }}%"
                                    title="Prioritas tinggi/kritis: {{ $severityTones['red'] }}"
                                ></div>
                            @endif
                            @if ($severityTones['yellow'] > 0)
                                <div
                                    class="h-full bg-amber-400"
                                    style="width: {{ ($severityTones['yellow'] / $severitySum) * 100 }}%"
                                    title="Prioritas sedang/rendah: {{ $severityTones['yellow'] }}"
                                ></div>
                            @endif
                            @if ($severityTones['neutral'] > 0)
                                <div
                                    class="h-full bg-slate-400"
                                    style="width: {{ ($severityTones['neutral'] / $severitySum) * 100 }}%"
                                    title="Informasi: {{ $severityTones['neutral'] }}"
                                ></div>
                            @endif
                        </div>

                        <div class="mt-3 grid grid-cols-3 gap-3 text-xs">
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-rose-600" aria-hidden="true"></span>
                                <div>
                                    <p class="text-slate-600">Tinggi / Kritis</p>
                                    <p class="font-semibold tabular-nums text-slate-900">{{ number_format($severityTones['red'], 0, ',', '.') }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-amber-400" aria-hidden="true"></span>
                                <div>
                                    <p class="text-slate-600">Sedang / Rendah</p>
                                    <p class="font-semibold tabular-nums text-slate-900">{{ number_format($severityTones['yellow'], 0, ',', '.') }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-slate-400" aria-hidden="true"></span>
                                <div>
                                    <p class="text-slate-600">Informasi</p>
                                    <p class="font-semibold tabular-nums text-slate-900">{{ number_format($severityTones['neutral'], 0, ',', '.') }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Panel terpisah: Indikasi AI (Heuristik, non-merah) --}}
                <section class="flex flex-col justify-between rounded-xl border border-indigo-200 bg-indigo-50/50 p-5" aria-labelledby="snapshot-ai-heading">
                    <div>
                        <span class="inline-flex items-center rounded-full bg-indigo-100 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-800 ring-1 ring-inset ring-indigo-200">
                            Terpisah dari Temuan Terkonfirmasi
                        </span>
                        <h2 id="snapshot-ai-heading" class="mt-3 text-sm font-semibold text-slate-900">
                            Indikasi AI (Heuristik)
                        </h2>
                        <p class="mt-2 text-3xl font-semibold tabular-nums text-indigo-950">
                            {{ number_format($aiSnapshotTotal, 0, ',', '.') }}
                            <span class="text-xs font-normal text-indigo-800">catatan</span>
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-slate-700">
                            Catatan ini dihasilkan dari pola heuristik terbatas pada teks laporan dan <strong>bukan bukti, tuduhan, atau persentase kepastian</strong> penggunaan AI.
                        </p>
                    </div>

                    <div class="mt-5 rounded-lg border border-indigo-200/80 bg-white/80 p-3 text-xs text-slate-700">
                        <p class="font-medium text-slate-900">Visibilitas Laporan Siswa</p>
                        <p class="mt-1">
                            Tidak disertakan pada PDF otomatis awal. Pembimbing dapat memilih catatan tertentu secara manual saat menyusun PDF tambahan.
                        </p>
                    </div>
                </section>
            </div>

            {{-- Rincian per kategori temuan terkonfirmasi --}}
            <section class="mt-6 rounded-xl border border-slate-200 bg-white p-5" aria-labelledby="snapshot-category-heading">
                <h2 id="snapshot-category-heading" class="text-sm font-semibold text-slate-900">
                    Rincian per Kategori Temuan
                </h2>
                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($snapshot['by_category'] as $catKey => $cat)
                        @php
                            $catWidth = $confirmedTotal > 0 ? round(($cat['total'] / $maxCategoryTotal) * 100, 1) : 0;
                        @endphp
                        <div class="rounded-lg border border-slate-200 bg-slate-50/60 p-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-medium text-slate-700">{{ $cat['label'] }}</span>
                                <span class="text-base font-semibold tabular-nums text-slate-900">{{ number_format($cat['total'], 0, ',', '.') }}</span>
                            </div>
                            <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                                <div
                                    class="h-full rounded-full bg-slate-700"
                                    style="width: {{ min(100, max(0, $catWidth)) }}%"
                                ></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Rincian per BAB / Bagian (by_section) --}}
            <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white" aria-labelledby="snapshot-section-heading">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 id="snapshot-section-heading" class="text-sm font-semibold text-slate-900">
                        Sebaran Temuan per Bagian / BAB
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-600">
                        Berdasarkan kode bagian terdeteksi pada temuan terkonfirmasi versi laporan terbaru.
                    </p>
                </div>

                @if (empty($snapshot['by_section']))
                    <div class="px-5 py-8 text-center text-sm text-slate-600">
                        Tidak ada temuan terkonfirmasi yang memiliki pemetaan bagian pada cakupan ini.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                                <tr>
                                    <th scope="col" class="px-5 py-3">Bagian / BAB</th>
                                    <th scope="col" class="w-48 px-4 py-3">Proporsi</th>
                                    <th scope="col" class="px-4 py-3 text-right">Struktur &amp; Substansi</th>
                                    <th scope="col" class="px-4 py-3 text-right">Format</th>
                                    <th scope="col" class="px-4 py-3 text-right">Bahasa &amp; EYD</th>
                                    <th scope="col" class="px-5 py-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @foreach ($snapshot['by_section'] as $sec)
                                    @php
                                        $secTotal = max(1, (int) $sec['total']);
                                        $outerPct = round(((int) $sec['total'] / $maxSectionTotal) * 100, 1);
                                        $structPct = ((int) $sec['structure_content'] / $secTotal) * 100;
                                        $fmtPct = ((int) $sec['format'] / $secTotal) * 100;
                                        $langPct = ((int) $sec['language'] / $secTotal) * 100;
                                    @endphp
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-5 py-3">
                                            <p class="font-medium text-slate-900">{{ $sec['label'] }}</p>
                                            <p class="text-[11px] text-slate-500">{{ $sec['code'] }}</p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                                                <div class="flex h-full overflow-hidden rounded-full" style="width: {{ min(100, max(4, $outerPct)) }}%">
                                                    @if ($sec['structure_content'] > 0)
                                                        <div class="h-full bg-sky-600" style="width: {{ $structPct }}%"></div>
                                                    @endif
                                                    @if ($sec['format'] > 0)
                                                        <div class="h-full bg-teal-600" style="width: {{ $fmtPct }}%"></div>
                                                    @endif
                                                    @if ($sec['language'] > 0)
                                                        <div class="h-full bg-amber-500" style="width: {{ $langPct }}%"></div>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($sec['structure_content'], 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($sec['format'], 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($sec['language'], 0, ',', '.') }}</td>
                                        <td class="px-5 py-3 text-right font-semibold tabular-nums text-slate-900">{{ number_format($sec['total'], 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="flex flex-wrap gap-4 border-t border-slate-100 bg-slate-50/50 px-5 py-3 text-xs text-slate-600">
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-sky-600"></span> Struktur, Substansi &amp; Referensi</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-teal-600"></span> Format Dokumen</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span> Bahasa &amp; EYD</span>
                    </div>
                @endif
            </section>
        @endif
    @else
        {{-- MODE HISTORICAL PROGRESS --}}
        @if (empty($historySeries))
            <section class="mt-4 rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <h2 class="text-base font-semibold text-slate-900">Belum Ada Riwayat Pemeriksaan Lintas Versi</h2>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-600">
                    Grafik perkembangan akan muncul setelah versi laporan siswa (V1, V2, dst.) selesai diperiksa pada cakupan filter ini.
                </p>
            </section>
        @else
            <div class="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-3">
                {{-- Grafik rata-rata temuan terkonfirmasi per versi --}}
                <section class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-2" aria-labelledby="history-confirmed-heading">
                    <h2 id="history-confirmed-heading" class="text-sm font-semibold text-slate-900">
                        Rata-rata Temuan Terkonfirmasi per Versi
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-600">
                        Menunjukkan rata-rata temuan per laporan agar perbandingan antara V1 dan versi revisi lebih adil meskipun jumlah pengumpul berbeda.
                    </p>

                    <div class="mt-5 space-y-4">
                        @foreach ($historySeries as $point)
                            @php
                                $avgPct = round(((float) $point['avg_confirmed'] / $maxHistoryAvgConfirmed) * 100, 1);
                                $pointConfirmed = max(1, (int) $point['confirmed_total']);
                                $structShare = ((int) $point['structure_content_total'] / $pointConfirmed) * 100;
                                $fmtShare = ((int) $point['format_total'] / $pointConfirmed) * 100;
                                $langShare = ((int) $point['language_total'] / $pointConfirmed) * 100;
                            @endphp
                            <div>
                                <div class="flex flex-wrap items-baseline justify-between gap-2 text-xs">
                                    <span class="font-semibold text-slate-900">
                                        {{ $point['version_label'] }}
                                        <span class="font-normal text-slate-500">({{ number_format($point['report_count'], 0, ',', '.') }} laporan)</span>
                                    </span>
                                    <span class="tabular-nums text-slate-700">
                                        Rata-rata <span class="font-semibold text-slate-900">{{ number_format($point['avg_confirmed'], 1, ',', '.') }}</span>
                                        &middot; Total {{ number_format($point['confirmed_total'], 0, ',', '.') }}
                                    </span>
                                </div>
                                <div class="mt-1.5 h-4 w-full overflow-hidden rounded-full bg-slate-100">
                                    <div class="flex h-full overflow-hidden rounded-full" style="width: {{ min(100, max($point['confirmed_total'] > 0 ? 3 : 0, $avgPct)) }}%">
                                        @if ($point['structure_content_total'] > 0)
                                            <div class="h-full bg-sky-600" style="width: {{ $structShare }}%"></div>
                                        @endif
                                        @if ($point['format_total'] > 0)
                                            <div class="h-full bg-teal-600" style="width: {{ $fmtShare }}%"></div>
                                        @endif
                                        @if ($point['language_total'] > 0)
                                            <div class="h-full bg-amber-500" style="width: {{ $langShare }}%"></div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-5 flex flex-wrap gap-4 border-t border-slate-100 pt-3 text-xs text-slate-600">
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-sky-600"></span> Struktur, Substansi &amp; Referensi</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-teal-600"></span> Format Dokumen</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span> Bahasa &amp; EYD</span>
                    </div>
                </section>

                {{-- Panel terpisah: tren catatan Indikasi AI per versi (non-merah) --}}
                <section class="rounded-xl border border-indigo-200 bg-indigo-50/50 p-5" aria-labelledby="history-ai-heading">
                    <span class="inline-flex items-center rounded-full bg-indigo-100 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-800 ring-1 ring-inset ring-indigo-200">
                        Heuristik Terpisah
                    </span>
                    <h2 id="history-ai-heading" class="mt-3 text-sm font-semibold text-slate-900">
                        Catatan Indikasi AI per Versi
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-700">
                        Bukan bukti pelanggaran atau persentase kepastian AI.
                    </p>

                    <div class="mt-4 space-y-3.5">
                        @foreach ($historySeries as $point)
                            @php
                                $aiWidth = round(((float) $point['avg_ai'] / $maxHistoryAvgAi) * 100, 1);
                            @endphp
                            <div>
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-semibold text-slate-900">{{ $point['version_label'] }}</span>
                                    <span class="tabular-nums text-indigo-950">
                                        Rata-rata <strong>{{ number_format($point['avg_ai'], 1, ',', '.') }}</strong>
                                        ({{ number_format($point['ai_total'], 0, ',', '.') }})
                                    </span>
                                </div>
                                <div class="mt-1 h-2.5 w-full overflow-hidden rounded-full bg-indigo-100">
                                    <div
                                        class="h-full rounded-full bg-indigo-500"
                                        style="width: {{ min(100, max($point['ai_total'] > 0 ? 3 : 0, $aiWidth)) }}%"
                                    ></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>

            {{-- Tabel rincian perbandingan lintas versi --}}
            <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white" aria-labelledby="history-table-heading">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 id="history-table-heading" class="text-sm font-semibold text-slate-900">
                        Tabel Perbandingan V1 → Revisi Berikutnya
                    </h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-5 py-3">Versi</th>
                                <th scope="col" class="px-4 py-3 text-right">Laporan</th>
                                <th scope="col" class="px-4 py-3 text-right">Struktur &amp; Substansi</th>
                                <th scope="col" class="px-4 py-3 text-right">Format</th>
                                <th scope="col" class="px-4 py-3 text-right">Bahasa &amp; EYD</th>
                                <th scope="col" class="px-4 py-3 text-right">Total Terkonfirmasi</th>
                                <th scope="col" class="px-4 py-3 text-right">Rata-rata</th>
                                <th scope="col" class="px-4 py-3 text-right">Perubahan</th>
                                <th scope="col" class="px-5 py-3 text-right text-indigo-800">Indikasi AI</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @php $prevAvg = null; @endphp
                            @foreach ($historySeries as $point)
                                @php
                                    $delta = $prevAvg !== null ? round((float) $point['avg_confirmed'] - $prevAvg, 1) : null;
                                    $prevAvg = (float) $point['avg_confirmed'];
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-3 font-semibold text-slate-900">{{ $point['version_label'] }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($point['report_count'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($point['structure_content_total'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($point['format_total'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($point['language_total'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-medium tabular-nums text-slate-900">{{ number_format($point['confirmed_total'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-semibold tabular-nums text-slate-900">{{ number_format($point['avg_confirmed'], 1, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right text-xs font-medium tabular-nums">
                                        @if ($delta === null)
                                            <span class="text-slate-400">Awal</span>
                                        @elseif ($delta < 0)
                                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-emerald-800 ring-1 ring-inset ring-emerald-200">
                                                {{ number_format($delta, 1, ',', '.') }}
                                            </span>
                                        @elseif ($delta > 0)
                                            <span class="rounded-full bg-amber-50 px-2 py-0.5 text-amber-900 ring-1 ring-inset ring-amber-200">
                                                +{{ number_format($delta, 1, ',', '.') }}
                                            </span>
                                        @else
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-slate-700">0,0</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right tabular-nums text-indigo-800">
                                        {{ number_format($point['ai_total'], 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    @endif

    {{-- Ringkasan operasional global: antrean & kapasitas penyimpanan --}}
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section class="rounded-xl border {{ $queue['needs_attention'] ? 'border-amber-200 bg-amber-50/40' : 'border-slate-200 bg-white' }} p-5" aria-labelledby="ops-queue-heading">
            <h2 id="ops-queue-heading" class="text-sm font-semibold text-slate-900">Kesehatan Antrean Pemeriksaan (Global)</h2>
            <p class="mt-0.5 text-xs text-slate-600">Tidak terpengaruh filter tanggal/kelas.</p>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-xs sm:grid-cols-3">
                <div class="rounded-lg border border-slate-200/80 bg-white p-3">
                    <dt class="text-slate-600">Run Aktif</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ number_format($queue['active_runs'], 0, ',', '.') }}</dd>
                </div>
                <div class="rounded-lg border border-slate-200/80 bg-white p-3">
                    <dt class="text-slate-600">Run Gagal</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums {{ $queue['failed_runs'] > 0 ? 'text-rose-700' : 'text-slate-900' }}">{{ number_format($queue['failed_runs'], 0, ',', '.') }}</dd>
                </div>
                <div class="rounded-lg border border-slate-200/80 bg-white p-3">
                    <dt class="text-slate-600">Queued Yatim</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums {{ $queue['orphaned_queued'] > 0 ? 'text-amber-800' : 'text-slate-900' }}">{{ number_format($queue['orphaned_queued'], 0, ',', '.') }}</dd>
                </div>
                <div class="rounded-lg border border-slate-200/80 bg-white p-3">
                    <dt class="text-slate-600">Stale Processing</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums {{ $queue['stale_processing'] > 0 ? 'text-amber-800' : 'text-slate-900' }}">{{ number_format($queue['stale_processing'], 0, ',', '.') }}</dd>
                </div>
                <div class="rounded-lg border border-slate-200/80 bg-white p-3">
                    <dt class="text-slate-600">Status Deleting</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums {{ $queue['deleting_submissions'] > 0 ? 'text-rose-700' : 'text-slate-900' }}">{{ number_format($queue['deleting_submissions'], 0, ',', '.') }}</dd>
                </div>
            </dl>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5" aria-labelledby="ops-storage-heading">
            <h2 id="ops-storage-heading" class="text-sm font-semibold text-slate-900">Penyimpanan Privat (Metadata DB)</h2>
            <p class="mt-0.5 text-xs text-slate-600">Dihitung dari catatan ukuran file tersimpan tanpa memindai disk.</p>
            <dl class="mt-4 grid grid-cols-1 gap-3 text-xs sm:grid-cols-3">
                <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3">
                    <dt class="text-slate-600">Total Pemakaian</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ $storage['formatted_total'] }}</dd>
                </div>
                <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3">
                    <dt class="text-slate-600">DOCX ({{ number_format($storage['docx_count'], 0, ',', '.') }} file)</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ $storage['formatted_docx'] }}</dd>
                </div>
                <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3">
                    <dt class="text-slate-600">PDF Selesai ({{ number_format($storage['pdf_count'], 0, ',', '.') }} file)</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ $storage['formatted_pdf'] }}</dd>
                </div>
            </dl>
        </section>
    </div>
</x-layouts.admin>