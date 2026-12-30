@php
    $readCount = max(0, (int) $counts['all'] - (int) $counts['unread']);
@endphp

<x-layouts.admin
    title="Notifikasi Pembimbing"
    subtitle="Pemberitahuan pengajuan baru, hasil pemeriksaan otomatis, dan status persetujuan"
>
    {{-- Filter tab & aksi tandai semua dibaca --}}
    <section class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
        <nav class="flex flex-wrap items-center gap-2" aria-label="Filter notifikasi">
            <a
                href="{{ route('admin.notifications.index') }}"
                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold transition {{ $filter === '' ? 'bg-slate-900 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                @if ($filter === '') aria-current="page" @endif
            >
                <span>Semua</span>
                <span class="rounded-full px-1.5 py-0.5 text-[11px] {{ $filter === '' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700' }}">
                    {{ number_format($counts['all'], 0, ',', '.') }}
                </span>
            </a>
            <a
                href="{{ route('admin.notifications.index', ['filter' => 'unread']) }}"
                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold transition {{ $filter === 'unread' ? 'bg-teal-700 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                @if ($filter === 'unread') aria-current="page" @endif
            >
                <span>Belum Dibaca</span>
                <span class="rounded-full px-1.5 py-0.5 text-[11px] {{ $filter === 'unread' ? 'bg-white/20 text-white' : 'bg-rose-100 text-rose-800' }}">
                    {{ number_format($counts['unread'], 0, ',', '.') }}
                </span>
            </a>
            <a
                href="{{ route('admin.notifications.index', ['filter' => 'read']) }}"
                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold transition {{ $filter === 'read' ? 'bg-slate-900 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                @if ($filter === 'read') aria-current="page" @endif
            >
                <span>Sudah Dibaca</span>
                <span class="rounded-full px-1.5 py-0.5 text-[11px] {{ $filter === 'read' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700' }}">
                    {{ number_format($readCount, 0, ',', '.') }}
                </span>
            </a>
        </nav>

        @if ($counts['unread'] > 0)
            <form method="POST" action="{{ route('admin.notifications.read-all') }}">
                @csrf
                @if ($filter !== '')
                    <input type="hidden" name="filter" value="{{ $filter }}">
                @endif
                <button
                    type="submit"
                    class="w-full rounded-lg border border-teal-700 bg-white px-3.5 py-2 text-xs font-semibold text-teal-800 hover:bg-teal-50 focus:outline-none focus:ring-2 focus:ring-teal-600 sm:w-auto"
                >
                    Tandai Semua Dibaca
                </button>
            </form>
        @endif
    </section>

    {{-- Daftar notifikasi --}}
    <section class="mt-5 overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="Daftar notifikasi">
        @forelse ($notifications as $notification)
            @php
                $isUnread = ! $notification->isRead();
                $submission = $notification->submission;
                $reportVersion = $notification->reportVersion;
            @endphp
            <article class="border-b border-slate-100 px-5 py-4 last:border-b-0 {{ $isUnread ? 'bg-teal-50/35' : 'bg-white' }}">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-inset {{ $notification->notification_type->badgeClass() }}">
                                {{ $notification->notification_type->label() }}
                            </span>
                            @if ($isUnread)
                                <span class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-semibold text-rose-800">
                                    <span class="h-1.5 w-1.5 rounded-full bg-rose-500" aria-hidden="true"></span>
                                    Baru
                                </span>
                            @endif
                            <span class="text-xs text-slate-500">
                                {{ $notification->created_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB
                            </span>
                        </div>

                        <h2 class="mt-2 text-sm font-semibold text-slate-900">{{ $notification->title }}</h2>
                        <p class="mt-1 text-sm text-slate-700">{{ $notification->message }}</p>

                        @if ($submission)
                            <div class="mt-2.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-600">
                                <span class="font-medium text-slate-800">{{ $submission->reference_number }}</span>
                                <span aria-hidden="true">&middot;</span>
                                <span>{{ $submission->student_name }}</span>
                                @if ($submission->class_name)
                                    <span aria-hidden="true">&middot;</span>
                                    <span>{{ $submission->class_name }}</span>
                                @endif
                                @if ($reportVersion)
                                    <span aria-hidden="true">&middot;</span>
                                    <span class="font-medium text-slate-800">{{ $reportVersion->versionLabel() }}</span>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                        @if ($submission)
                            <a
                                href="{{ route('admin.submissions.show', $submission) }}"
                                class="inline-flex items-center rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                            >
                                Buka Pengajuan
                            </a>
                        @endif

                        @if ($isUnread)
                            <form method="POST" action="{{ route('admin.notifications.read', $notification) }}">
                                @csrf
                                @if ($filter !== '')
                                    <input type="hidden" name="filter" value="{{ $filter }}">
                                @endif
                                <button
                                    type="submit"
                                    class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                                >
                                    Tandai Dibaca
                                </button>
                            </form>
                        @else
                            <span class="text-[11px] text-slate-500">
                                Dibaca {{ $notification->read_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB
                            </span>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="px-5 py-12 text-center">
                <h2 class="text-sm font-semibold text-slate-900">
                    @if ($filter === 'unread')
                        Tidak ada notifikasi yang belum dibaca
                    @elseif ($filter === 'read')
                        Belum ada notifikasi yang sudah dibaca
                    @else
                        Belum ada notifikasi aktivitas
                    @endif
                </h2>
                <p class="mt-1 text-xs text-slate-600">
                    Pemberitahuan akan muncul otomatis saat siswa mengunggah laporan, pemeriksaan selesai, atau terjadi kendala proses.
                </p>
            </div>
        @endforelse
    </section>

    @if ($notifications->hasPages())
        <div class="mt-5">
            {{ $notifications->links() }}
        </div>
    @endif
</x-layouts.admin>