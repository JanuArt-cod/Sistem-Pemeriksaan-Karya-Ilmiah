@props([
    'title' => 'Ringkasan',
    'subtitle' => null,
])

@php
    $unreadNotificationsCount = 0;

    if (auth()->check() && \Illuminate\Support\Facades\Schema::hasTable('admin_notifications')) {
        $unreadNotificationsCount = \App\Models\AdminNotification::query()
            ->where('user_id', auth()->id())
            ->unread()
            ->count();
    }

    $unreadNotificationsBadge = $unreadNotificationsCount > 99 ? '99+' : (string) $unreadNotificationsCount;
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} — SIRAPI Admin</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased"
    x-data="{ sidebarOpen: false, logoutModalOpen: false }"
    @keydown.escape.window="sidebarOpen = false; logoutModalOpen = false"
>
    {{-- Overlay sidebar khusus layar kecil --}}
    <div
        x-show="sidebarOpen"
        x-cloak
        x-transition.opacity
        class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden"
        @click="sidebarOpen = false"
        aria-hidden="true"
    ></div>

    {{-- Sidebar mobile --}}
    <aside
        x-show="sidebarOpen"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="-translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="-translate-x-full"
        class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col bg-slate-900 text-slate-100 lg:hidden"
        aria-label="Navigasi admin mobile"
    >
        <div class="flex h-16 items-center justify-between border-b border-slate-800 px-5">
            <div>
                <p class="text-base font-semibold tracking-tight text-white">SIRAPI</p>
                <p class="text-xs text-slate-400">Panel Pembimbing PKL</p>
            </div>
            <button
                type="button"
                class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-slate-300 hover:bg-slate-800 hover:text-white focus:outline-none focus:ring-2 focus:ring-teal-500"
                @click="sidebarOpen = false"
                aria-label="Tutup menu navigasi"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
            <a
                href="{{ route('admin.dashboard') }}"
                class="flex items-center justify-between rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.dashboard') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif
            >
                <span>Ringkasan</span>
            </a>
            <a
                href="{{ route('admin.juknis.index') }}"
                class="flex items-center justify-between rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.juknis.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.juknis.*')) aria-current="page" @endif
            >
                <span>Juknis &amp; Aturan</span>
            </a>
            <a
                href="{{ route('admin.submissions.index') }}"
                class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.submissions.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.submissions.*')) aria-current="page" @endif
            >
                <span>Pengajuan Laporan</span>
            </a>
            <a
                href="{{ route('admin.access-links.index') }}"
                class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.access-links.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.access-links.*')) aria-current="page" @endif
            >
                <span>Tautan Privat</span>
            </a>
            <a
                href="{{ route('admin.analytics.index') }}"
                class="flex items-center justify-between rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.analytics.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.analytics.*')) aria-current="page" @endif
            >
                <span>Statistik</span>
            </a>
            <a
                href="{{ route('admin.notifications.index') }}"
                class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.notifications.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.notifications.*')) aria-current="page" @endif
            >
                <span>Notifikasi</span>
                @if ($unreadNotificationsCount > 0)
                    <span
                        class="inline-flex min-w-5 items-center justify-center rounded-full bg-rose-500 px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white"
                        aria-label="{{ $unreadNotificationsCount }} notifikasi belum dibaca"
                    >
                        {{ $unreadNotificationsBadge }}
                    </span>
                @endif
            </a>
        </nav>

        <div class="border-t border-slate-800 p-4">
            <p class="truncate text-sm font-medium text-white">{{ auth()->user()?->name ?? 'Pembimbing PKL' }}</p>
            <p class="text-xs text-slate-400">Admin Pembimbing</p>
            <button
                type="button"
                class="mt-3 w-full rounded-lg border border-slate-700 px-3 py-2 text-sm font-medium text-slate-200 hover:bg-slate-800 hover:text-white focus:outline-none focus:ring-2 focus:ring-teal-500"
                @click="sidebarOpen = false; logoutModalOpen = true"
            >
                Keluar
            </button>
        </div>
    </aside>

    {{-- Sidebar desktop --}}
    <aside
        class="hidden lg:fixed lg:inset-y-0 lg:left-0 lg:flex lg:w-64 lg:flex-col lg:bg-slate-900 lg:text-slate-100"
        aria-label="Navigasi admin"
    >
        <div class="flex h-16 flex-col justify-center border-b border-slate-800 px-5">
            <p class="text-base font-semibold tracking-tight text-white">SIRAPI</p>
            <p class="text-xs text-slate-400">SMK Bina Insan Mandiri</p>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
            <a
                href="{{ route('admin.dashboard') }}"
                class="flex items-center justify-between rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.dashboard') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif
            >
                <span>Ringkasan</span>
            </a>
            <a
                href="{{ route('admin.juknis.index') }}"
                class="flex items-center justify-between rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.juknis.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.juknis.*')) aria-current="page" @endif
            >
                <span>Juknis &amp; Aturan</span>
            </a>
            <a
                href="{{ route('admin.submissions.index') }}"
                class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.submissions.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.submissions.*')) aria-current="page" @endif
            >
                <span>Pengajuan Laporan</span>
            </a>
            <a
                href="{{ route('admin.access-links.index') }}"
                class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.access-links.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.access-links.*')) aria-current="page" @endif
            >
                <span>Tautan Privat</span>
            </a>
            <a
                href="{{ route('admin.analytics.index') }}"
                class="flex items-center justify-between rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.analytics.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.analytics.*')) aria-current="page" @endif
            >
                <span>Statistik</span>
            </a>
            <a
                href="{{ route('admin.notifications.index') }}"
                class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs('admin.notifications.*') ? 'bg-teal-700 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                @if (request()->routeIs('admin.notifications.*')) aria-current="page" @endif
            >
                <span>Notifikasi</span>
                @if ($unreadNotificationsCount > 0)
                    <span
                        class="inline-flex min-w-5 items-center justify-center rounded-full bg-rose-500 px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white"
                        aria-label="{{ $unreadNotificationsCount }} notifikasi belum dibaca"
                    >
                        {{ $unreadNotificationsBadge }}
                    </span>
                @endif
            </a>
        </nav>

        <div class="border-t border-slate-800 p-4">
            <p class="truncate text-sm font-medium text-white">{{ auth()->user()?->name ?? 'Pembimbing PKL' }}</p>
            <p class="text-xs text-slate-400">Admin Pembimbing</p>
            <button
                type="button"
                class="mt-3 w-full rounded-lg border border-slate-700 px-3 py-2 text-sm font-medium text-slate-200 hover:bg-slate-800 hover:text-white focus:outline-none focus:ring-2 focus:ring-teal-500"
                @click="logoutModalOpen = true"
            >
                Keluar
            </button>
        </div>
    </aside>

    {{-- Area konten utama --}}
    <div class="flex min-h-screen flex-col lg:pl-64">
        <header class="sticky top-0 z-30 flex min-h-16 items-center justify-between gap-4 border-b border-slate-200 bg-white px-4 py-3 sm:px-6">
            <div class="flex min-w-0 items-center gap-3">
                <button
                    type="button"
                    class="relative inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-teal-600 lg:hidden"
                    @click="sidebarOpen = true"
                    aria-label="Buka menu navigasi"
                    :aria-expanded="sidebarOpen.toString()"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    @if ($unreadNotificationsCount > 0)
                        <span class="absolute -right-1 -top-1 inline-flex h-3 w-3 rounded-full bg-rose-500 ring-2 ring-white" aria-hidden="true"></span>
                    @endif
                </button>
                <div class="min-w-0">
                    <h1 class="truncate text-lg font-semibold text-slate-900">{{ $title }}</h1>
                    @if ($subtitle)
                        <p class="truncate text-xs text-slate-600">{{ $subtitle }}</p>
                    @endif
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-3">
                @if ($unreadNotificationsCount > 0)
                    <a
                        href="{{ route('admin.notifications.index', ['filter' => 'unread']) }}"
                        class="hidden items-center gap-1.5 rounded-full bg-rose-50 px-3 py-1 text-xs font-medium text-rose-800 ring-1 ring-inset ring-rose-200 hover:bg-rose-100 sm:inline-flex"
                    >
                        <span class="h-2 w-2 rounded-full bg-rose-500" aria-hidden="true"></span>
                        {{ $unreadNotificationsBadge }} notifikasi baru
                    </a>
                @endif
                <span class="hidden text-sm text-slate-600 sm:inline">
                    {{ auth()->user()?->name ?? 'Pembimbing PKL' }}
                </span>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600 lg:hidden"
                    @click="logoutModalOpen = true"
                >
                    Keluar
                </button>
            </div>
        </header>

        <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
            @if (session('status'))
                <div
                    role="status"
                    class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"
                >
                    {{ session('status') }}
                </div>
            @endif

            @if (session('error'))
                <div
                    role="alert"
                    class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
                >
                    {{ session('error') }}
                </div>
            @endif

            {{ $slot }}
        </main>

        <footer class="border-t border-slate-200 bg-white px-4 py-4 text-xs text-slate-500 sm:px-6 lg:px-8">
            SIRAPI — Sistem Informasi Revisi Laporan PKL &middot; SMK Bina Insan Mandiri
        </footer>
    </div>

    {{-- Dialog konfirmasi keluar --}}
    <div
        x-show="logoutModalOpen"
        x-cloak
        x-transition.opacity
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="logout-modal-title"
        @click.self="logoutModalOpen = false"
    >
        <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
            <h2 id="logout-modal-title" class="text-base font-semibold text-slate-900">
                Keluar dari Dashboard?
            </h2>
            <p class="mt-2 text-sm text-slate-600">
                Sesi pembimbing Anda akan diakhiri dan Anda perlu login kembali untuk mengakses halaman admin.
            </p>

            <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
                    @click="logoutModalOpen = false"
                >
                    Batal
                </button>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button
                        type="submit"
                        class="w-full rounded-lg bg-rose-700 px-4 py-2 text-sm font-medium text-white hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-600 sm:w-auto"
                    >
                        Ya, Keluar
                    </button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>