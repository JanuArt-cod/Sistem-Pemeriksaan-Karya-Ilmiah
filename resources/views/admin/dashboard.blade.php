<x-layouts.admin
    title="Ringkasan"
    subtitle="Panel pemantauan laporan PKL — SMK Bina Insan Mandiri"
>
    {{-- Status Juknis Aktif --}}
    @if ($activeJuknis['juknis'])
        <section class="mb-6 rounded-xl border border-teal-200 bg-teal-50/70 p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-800">
                        Juknis Aktif Saat Ini
                    </p>
                    <h2 class="mt-0.5 text-base font-semibold text-slate-900">
                        Versi {{ $activeJuknis['juknis']->version_number }} &mdash; {{ $activeJuknis['juknis']->title }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-700">
                        {{ $activeJuknis['enabled_rules_count'] }} aturan aktif digunakan untuk mengunci pengajuan siswa baru.
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap gap-2">
                    <a
                        href="{{ route('admin.juknis.show', $activeJuknis['juknis']) }}"
                        class="inline-flex items-center rounded-lg border border-teal-300 bg-white px-3 py-2 text-xs font-medium text-teal-900 hover:bg-teal-100"
                    >
                        Lihat Juknis
                    </a>
                    <a
                        href="{{ route('admin.submissions.index') }}"
                        class="inline-flex items-center rounded-lg bg-teal-700 px-3 py-2 text-xs font-medium text-white hover:bg-teal-800"
                    >
                        Kelola Pengajuan
                    </a>
                </div>
            </div>
        </section>
    @else
        <section
            role="alert"
            class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-5"
        >
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-amber-950">Belum Ada Versi Juknis Aktif</h2>
                    <p class="mt-1 text-sm text-amber-900">
                        Siswa tidak dapat mengirim pengajuan baru sebelum satu versi juknis diaktifkan.
                    </p>
                </div>
                <a
                    href="{{ route('admin.juknis.index') }}"
                    class="inline-flex w-fit shrink-0 items-center rounded-lg bg-amber-700 px-3 py-2 text-xs font-medium text-white hover:bg-amber-800"
                >
                    Atur Juknis
                </a>
            </div>
        </section>
    @endif

    {{-- Peringatan Antrean / Penghapusan Tertunda --}}
    @if ($queue['needs_attention'])
        <section
            role="alert"
            class="mb-6 rounded-xl border border-rose-200 bg-rose-50 px-5 py-4"
            aria-labelledby="peringatan-antrean-heading"
        >
            <h2 id="peringatan-antrean-heading" class="text-sm font-semibold text-rose-900">
                Perlu Perhatian Operasional
            </h2>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-rose-800">
                @if ($queue['failed_runs'] > 0)
                    <li>{{ $queue['failed_runs'] }} proses pemeriksaan berstatus <strong>gagal</strong>.</li>
                @endif
                @if ($queue['orphaned_queued'] > 0)
                    <li>{{ $queue['orphaned_queued'] }} proses pemeriksaan tertahan di status <strong>menunggu antrean</strong> lebih dari 10 menit.</li>
                @endif
                @if ($queue['stale_processing'] > 0)
                    <li>{{ $queue['stale_processing'] }} proses pemeriksaan melebihi batas waktu eksekusi sementara.</li>
                @endif
                @if ($queue['deleting_submissions'] > 0)
                    <li>{{ $queue['deleting_submissions'] }} pengajuan sedang tertahan pada proses penghapusan.</li>
                @endif
            </ul>
        </section>
    @endif

    {{-- 6 Kartu KPI Pengajuan --}}
    <section aria-labelledby="ringkasan-heading">
        <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
            <h2 id="ringkasan-heading" class="text-sm font-semibold uppercase tracking-wide text-slate-600">
                Ringkasan Pengajuan
            </h2>
            <p class="text-xs text-slate-500">
                Snapshot kondisi terkini seluruh pengajuan aktif &middot; tidak termasuk pengajuan berstatus <em>sedang dihapus</em> ({{ $kpis['deleting'] }}).
            </p>
        </div>

        @php
            $summaryCards = [
                [
                    'label' => 'Total pengajuan',
                    'value' => $kpis['total'],
                    'note' => 'Semua status selain sedang dihapus',
                    'tone' => 'text-slate-900',
                    'href' => route('admin.submissions.index'),
                ],
                [
                    'label' => 'Laporan baru',
                    'value' => $kpis['new_reports'],
                    'note' => 'Status versi terbaru: terunggah / antrean',
                    'tone' => 'text-teal-800',
                    'href' => route('admin.submissions.index', ['status' => 'active']),
                ],
                [
                    'label' => 'Sedang diproses',
                    'value' => $kpis['processing'],
                    'note' => 'Ekstraksi, aturan, atau menyusun PDF',
                    'tone' => 'text-amber-800',
                    'href' => route('admin.submissions.index', ['status' => 'active']),
                ],
                [
                    'label' => 'Hasil tersedia / perlu revisi',
                    'value' => $kpis['needs_revision'],
                    'note' => 'Pengajuan belum ACC dengan hasil selesai',
                    'tone' => 'text-sky-800',
                    'href' => route('admin.submissions.index', ['status' => 'active']),
                ],
                [
                    'label' => 'Gagal diproses',
                    'value' => $kpis['failed'],
                    'note' => 'Versi terbaru gagal pada antrean/PDF',
                    'tone' => $kpis['failed'] > 0 ? 'text-rose-700' : 'text-slate-900',
                    'href' => route('admin.submissions.index'),
                ],
                [
                    'label' => 'Laporan disetujui',
                    'value' => $kpis['approved'],
                    'note' => 'Finalisasi selesai & upload revisi terkunci',
                    'tone' => 'text-emerald-800',
                    'href' => route('admin.submissions.index', ['status' => 'approved']),
                ],
            ];
        @endphp

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($summaryCards as $card)
                <a
                    href="{{ $card['href'] }}"
                    class="group rounded-xl border border-slate-200 bg-white p-5 transition hover:border-teal-300 hover:shadow-sm"
                >
                    <p class="text-sm font-medium text-slate-600 group-hover:text-teal-900">{{ $card['label'] }}</p>
                    <p class="mt-2 text-3xl font-semibold tabular-nums {{ $card['tone'] }}">
                        {{ number_format($card['value'], 0, ',', '.') }}
                    </p>
                    <p class="mt-2 text-xs text-slate-500">{{ $card['note'] }}</p>
                </a>
            @endforeach
        </div>
    </section>

    {{-- Snapshot Temuan Non-AI vs Indikasi AI --}}
    <section class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3" aria-labelledby="snapshot-heading">
        <div class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-2">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 id="snapshot-heading" class="text-base font-semibold text-slate-900">
                        Temuan Non-AI Terkini (Current Snapshot)
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Basis data: {{ $snapshot['sample']['versions_with_completed_run'] }} dari {{ $snapshot['sample']['submissions_in_scope'] }} pengajuan selesai diperiksa
                    </p>
                </div>
                <a
                    href="{{ route('admin.analytics.index') }}"
                    class="shrink-0 text-xs font-medium text-teal-700 hover:text-teal-900 hover:underline"
                >
                    Lihat statistik &rarr;
                </a>
            </div>

            @if ($snapshot['sample']['versions_with_completed_run'] === 0)
                <div class="mt-4 rounded-lg border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-600">
                    Belum ada versi laporan terbaru yang selesai diperiksa. Angka statistik temuan akan terisi otomatis setelah pemeriksaan selesai.
                </div>
            @else
                @php
                    $maxGroupTotal = max(1, (int) collect($snapshot['groups'])->max('total'));
                @endphp

                <div class="mt-4 space-y-4">
                    @foreach ($snapshot['groups'] as $group)
                        @php
                            $widthPct = $group['total'] > 0 ? max(4, (int) round(($group['total'] / $maxGroupTotal) * 100)) : 0;
                        @endphp
                        <div>
                            <div class="mb-1 flex items-baseline justify-between gap-2 text-sm">
                                <span class="font-medium text-slate-800">{{ $group['label'] }}</span>
                                <span class="font-semibold tabular-nums text-slate-900">{{ number_format($group['total'], 0, ',', '.') }}</span>
                            </div>
                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                                <div class="h-full rounded-full {{ $group['bar_class'] }}" style="width: {{ $widthPct }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-4 text-xs">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-3 py-1 font-medium text-rose-800 ring-1 ring-inset ring-rose-200">
                        Penanda Merah (Wajib Diperbaiki): {{ number_format($snapshot['severity_tones']['red'], 0, ',', '.') }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1 font-medium text-amber-900 ring-1 ring-inset ring-amber-200">
                        Penanda Kuning (Perlu Diperhatikan): {{ number_format($snapshot['severity_tones']['yellow'], 0, ',', '.') }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 font-medium text-slate-700 ring-1 ring-inset ring-slate-200">
                        Catatan Info: {{ number_format($snapshot['severity_tones']['neutral'], 0, ',', '.') }}
                    </span>
                </div>

                @if ($snapshot['sample']['versions_without_completed_run'] > 0)
                    <p class="mt-3 text-xs text-slate-500">
                        {{ $snapshot['sample']['versions_without_completed_run'] }} pengajuan belum dihitung karena versi terbarunya belum selesai diperiksa.
                    </p>
                @endif
            @endif
        </div>

        <div class="flex flex-col gap-4">
            {{-- Indikasi AI Dipisahkan --}}
            <div class="rounded-xl border border-slate-300 bg-slate-50 p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">
                    Indikasi AI &mdash; Metrik Terpisah
                </p>
                <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-800">
                    {{ number_format($snapshot['ai_total'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-slate-600">
                    catatan heuristik pada versi terbaru yang selesai diperiksa ({{ $snapshot['sample']['versions_with_completed_run'] }} laporan).
                </p>
                <p class="mt-3 rounded-lg bg-white px-3 py-2 text-xs text-slate-600 ring-1 ring-inset ring-slate-200">
                    Heuristik terbatas <strong>bukan bukti atau tuduhan</strong> dan tidak dijumlahkan ke kesalahan terkonfirmasi. Tidak masuk PDF otomatis awal.
                </p>
            </div>

            {{-- Antrean & Kapasitas Penyimpanan --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5">
                <h3 class="text-sm font-semibold text-slate-900">Antrean &amp; Penyimpanan Privat</h3>
                <dl class="mt-3 space-y-2 text-xs text-slate-600">
                    <div class="flex items-center justify-between gap-2">
                        <dt>Run antrean / aktif</dt>
                        <dd class="font-semibold tabular-nums text-slate-900">{{ $queue['active_runs'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt>DOCX tersimpan ({{ $storage['docx_count'] }} file)</dt>
                        <dd class="font-semibold tabular-nums text-slate-900">{{ $storage['formatted_docx'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt>PDF selesai ({{ $storage['pdf_count'] }} file)</dt>
                        <dd class="font-semibold tabular-nums text-slate-900">{{ $storage['formatted_pdf'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2">
                        <dt class="font-medium text-slate-800">Total kapasitas terpakai</dt>
                        <dd class="font-semibold tabular-nums text-teal-800">{{ $storage['formatted_total'] }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    {{-- Pengajuan Terbaru & Notifikasi Terbaru --}}
    <section class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-2">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-slate-900">Pengajuan Terbaru</h2>
                <a
                    href="{{ route('admin.submissions.index') }}"
                    class="text-xs font-medium text-teal-700 hover:text-teal-900 hover:underline"
                >
                    Lihat semua &rarr;
                </a>
            </div>

            @if ($recentSubmissions->isEmpty())
                <div class="mt-4 rounded-lg border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-600">
                    Belum ada pengajuan laporan siswa yang masuk.
                </div>
            @else
                {{-- Kartu untuk layar kecil --}}
                <div class="mt-4 space-y-3 md:hidden">
                    @foreach ($recentSubmissions as $item)
                        @php
                            $sub = $item['submission'];
                            $latest = $sub->latestReportVersion;
                        @endphp
                        <a
                            href="{{ route('admin.submissions.show', $sub) }}"
                            class="block rounded-lg border border-slate-200 p-4 hover:border-teal-300"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ $sub->student_name }}</p>
                                    <p class="text-xs text-slate-500">{{ $sub->class_name }} &middot; {{ $sub->reference_number }}</p>
                                </div>
                                <span class="inline-flex shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $sub->status->badgeClass() }}">
                                    {{ $sub->status->label() }}
                                </span>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                                <span>{{ $latest ? $latest->versionLabel() : '-' }}</span>
                                @if ($latest)
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $latest->processing_status->badgeClass() }}">
                                        {{ $latest->processing_status->label() }}
                                    </span>
                                @endif
                                @if ($item['confirmed_count'] !== null)
                                    <span class="text-slate-700">{{ $item['confirmed_count'] }} temuan</span>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </div>

                {{-- Tabel untuk layar medium ke atas --}}
                <div class="mt-4 hidden overflow-x-auto md:block">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead>
                            <tr class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <th class="pb-2 pr-4">Siswa</th>
                                <th class="pb-2 pr-4">Referensi</th>
                                <th class="pb-2 pr-4">Versi</th>
                                <th class="pb-2 pr-4">Status Proses</th>
                                <th class="pb-2 text-right">Temuan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($recentSubmissions as $item)
                                @php
                                    $sub = $item['submission'];
                                    $latest = $sub->latestReportVersion;
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="py-3 pr-4">
                                        <a href="{{ route('admin.submissions.show', $sub) }}" class="font-medium text-slate-900 hover:text-teal-800 hover:underline">
                                            {{ $sub->student_name }}
                                        </a>
                                        <p class="text-xs text-slate-500">{{ $sub->class_name }}</p>
                                    </td>
                                    <td class="py-3 pr-4 font-mono text-xs text-slate-700">
                                        {{ $sub->reference_number }}
                                    </td>
                                    <td class="py-3 pr-4 text-xs font-medium text-slate-700">
                                        {{ $latest ? $latest->versionLabel() : '-' }}
                                    </td>
                                    <td class="py-3 pr-4">
                                        @if ($latest)
                                            <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $latest->processing_status->badgeClass() }}">
                                                {{ $latest->processing_status->label() }}
                                            </span>
                                        @else
                                            <span class="text-xs text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="py-3 text-right text-xs tabular-nums">
                                        @if ($item['confirmed_count'] !== null)
                                            <span class="font-semibold text-slate-900">{{ $item['confirmed_count'] }}</span>
                                            @if (($item['ai_count'] ?? 0) > 0)
                                                <span class="ml-1 text-slate-500">(+{{ $item['ai_count'] }} AI)</span>
                                            @endif
                                        @else
                                            <span class="text-slate-400">&mdash;</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-slate-900">Notifikasi Terbaru</h2>
                <a
                    href="{{ route('admin.notifications.index') }}"
                    class="text-xs font-medium text-teal-700 hover:text-teal-900 hover:underline"
                >
                    Lihat semua &rarr;
                </a>
            </div>

            @if ($recentNotifications->isEmpty())
                <p class="mt-4 rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 text-sm text-slate-600">
                    Belum ada notifikasi aktivitas untuk akun pembimbing.
                </p>
            @else
                <ul class="mt-4 divide-y divide-slate-100">
                    @foreach ($recentNotifications as $notification)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex items-start justify-between gap-2">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $notification->notification_type->badgeClass() }}">
                                    {{ $notification->notification_type->label() }}
                                </span>
                                @if (! $notification->isRead())
                                    <span class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-rose-800">
                                        Baru
                                    </span>
                                @endif
                            </div>
                            <p class="mt-1.5 text-sm font-medium text-slate-900">
                                @if ($notification->submission)
                                    <a href="{{ route('admin.submissions.show', $notification->submission) }}" class="hover:text-teal-800 hover:underline">
                                        {{ $notification->title }}
                                    </a>
                                @else
                                    {{ $notification->title }}
                                @endif
                            </p>
                            <p class="mt-0.5 text-xs text-slate-600">
                                {{ \Illuminate\Support\Str::limit($notification->message, 120) }}
                            </p>
                            <p class="mt-1 text-[11px] text-slate-400">
                                {{ $notification->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                            </p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
</x-layouts.admin>