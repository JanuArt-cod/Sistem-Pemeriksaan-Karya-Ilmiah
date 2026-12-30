@props([
    'title' => 'SIRAPI — Sistem Revisi Laporan PKL',
    'subtitle' => null,
    'robots' => 'noindex, nofollow, noarchive',
])

@php
    $isAccessPage = request()->routeIs('submissions.access.create');
    $shouldOpenAccessModal = ! $isAccessPage && $errors->has('access_input');
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="{{ $robots }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased">
    <div
        class="relative flex min-h-screen flex-col"
        x-data="{
            accessModalOpen: @js($shouldOpenAccessModal),
            accessSubmitting: false,
            openAccessModal() {
                this.accessModalOpen = true;
                this.$nextTick(() => this.$refs.modalAccessInput?.focus());
            },
            closeAccessModal() {
                this.accessModalOpen = false;
            }
        }"
        @open-access-modal.window="openAccessModal()"
        @keydown.escape.window="if (accessModalOpen) closeAccessModal()"
    >
        <div class="pointer-events-none fixed inset-0 -z-10 sirapi-dot-grid-light opacity-70" aria-hidden="true"></div>
        <div class="pointer-events-none fixed inset-x-0 top-0 -z-10 h-72 bg-gradient-to-b from-teal-50/90 via-slate-50/60 to-transparent" aria-hidden="true"></div>

        <header class="sticky top-0 z-20 border-b border-slate-200/80 bg-white/90 backdrop-blur">
            <div class="mx-auto flex w-full max-w-4xl items-center justify-between gap-2 px-4 py-3 sm:gap-3 sm:px-6">
                <a href="{{ route('submissions.create') }}" class="flex min-w-0 items-center gap-2.5 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2 sm:gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-teal-700 to-slate-900 text-xs font-bold tracking-tight text-white shadow-sm sm:h-10 sm:w-10 sm:text-sm">
                        SR
                    </div>
                    <div class="min-w-0">
                        <div class="text-sm font-bold tracking-tight text-slate-900 sm:text-base">SIRAPI</div>
                        <div class="hidden truncate text-xs text-slate-600 sm:block">
                            {{ $subtitle ?? 'Sistem Revisi Laporan PKL' }}
                        </div>
                    </div>
                </a>

                <nav class="flex shrink-0 items-center gap-1.5 sm:gap-2" aria-label="Navigasi publik">
                    @if ($isAccessPage)
                        <a
                            href="{{ route('submissions.access.create') }}"
                            aria-current="page"
                            class="inline-flex min-h-[40px] shrink-0 items-center rounded-lg border border-teal-300 bg-teal-50 px-2.5 py-1.5 text-xs font-semibold text-teal-900 shadow-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 sm:px-3 sm:text-sm"
                        >
                            <span class="sm:hidden">Tautan</span>
                            <span class="hidden sm:inline">Tautan Privat</span>
                        </a>
                    @else
                        <a
                            href="{{ route('submissions.access.create') }}"
                            @click.prevent="openAccessModal()"
                            aria-haspopup="dialog"
                            class="inline-flex min-h-[40px] shrink-0 items-center rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 shadow-xs transition hover:border-teal-300 hover:bg-teal-50 hover:text-teal-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 sm:px-3 sm:text-sm"
                        >
                            <span class="sm:hidden">Tautan</span>
                            <span class="hidden sm:inline">Tautan Privat</span>
                        </a>
                    @endif

                    <a
                        href="{{ route('submissions.create') }}"
                        class="inline-flex min-h-[40px] shrink-0 items-center rounded-lg bg-teal-700 px-2.5 py-1.5 text-xs font-semibold text-white shadow-xs transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 sm:px-3 sm:text-sm"
                    >
                        <span class="sm:hidden">Ajukan</span>
                        <span class="hidden sm:inline">Pengajuan Baru</span>
                    </a>
                </nav>
            </div>
        </header>

        <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-6 sm:px-6 sm:py-8">
            @if (session('status'))
                <div
                    role="status"
                    class="mb-5 flex items-start gap-3 rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-950 shadow-xs"
                >
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-teal-700" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M18 10A8 8 0 1 1 2 10a8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" />
                    </svg>
                    <p class="leading-relaxed">{{ session('status') }}</p>
                </div>
            @endif

            @if (session('error'))
                <div
                    role="alert"
                    class="mb-5 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900 shadow-xs"
                >
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-rose-700" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M18 10A8 8 0 1 1 2 10a8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                    </svg>
                    <p class="leading-relaxed">{{ session('error') }}</p>
                </div>
            @endif

            {{ $slot }}
        </main>

        <footer class="mt-auto border-t border-slate-200/80 bg-white/80">
            <div class="mx-auto flex w-full max-w-4xl flex-col gap-2 px-4 py-5 text-xs text-slate-600 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <p class="leading-relaxed">
                    Dokumen laporan disimpan secara privat di server sekolah dan tidak dikirim ke layanan AI eksternal.
                </p>
                <div class="flex shrink-0 flex-wrap items-center gap-4">
                    {{-- <a
                        href="{{ route('submissions.access.create') }}"
                        class="w-fit font-medium text-slate-600 underline-offset-4 transition hover:text-teal-800 hover:underline"
                    >
                        Akses Tautan Privat
                    </a> --}}
                    <a
                        href="{{ route('admin.login') }}"
                        class="w-fit font-medium text-slate-500 underline-offset-4 transition hover:text-teal-800 hover:underline"
                    >
                        Akses Pembimbing
                    </a>
                </div>
            </div>
        </footer>

        @if (! $isAccessPage)
            <div
                x-show="accessModalOpen"
                x-cloak
                style="display: none;"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
                role="dialog"
                aria-modal="true"
                aria-labelledby="access-modal-title"
                @click.self="closeAccessModal()"
            >
                <div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-5 shadow-xl sm:p-6">
                    <div class="flex items-start justify-between gap-3">
                        <div class="space-y-1">
                            <h2 id="access-modal-title" class="text-lg font-bold text-slate-900">
                                Akses Tautan Privat Laporan
                            </h2>
                            <p class="text-xs leading-relaxed text-slate-600 sm:text-sm">
                                Tempelkan tautan privat lengkap (<span class="font-mono">.../laporan/TOKEN</span>) atau token privat dari pengajuan pertama Anda.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="closeAccessModal()"
                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
                            aria-label="Tutup dialog"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <form
                        method="POST"
                        action="{{ route('submissions.access.store') }}"
                        class="mt-4 space-y-4"
                        @submit="accessSubmitting = true"
                    >
                        @csrf

                        <div class="space-y-1.5">
                            <label for="modal_access_input" class="block text-sm font-semibold text-slate-800">
                                Tautan Privat atau Token
                            </label>
                            <input
                                x-ref="modalAccessInput"
                                id="modal_access_input"
                                name="access_input"
                                type="text"
                                value="{{ old('access_input') }}"
                                required
                                maxlength="500"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false"
                                placeholder="Tempel tautan atau token privat Anda"
                                class="block min-h-[46px] w-full rounded-xl border bg-white px-3.5 py-2.5 font-mono text-sm text-slate-900 shadow-xs transition placeholder:font-sans placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('access_input') ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-600 focus:ring-teal-100' }}"
                                @error('access_input') aria-invalid="true" aria-describedby="modal_access_input_error" @enderror
                            >
                            @error('access_input')
                                <p id="modal_access_input_error" role="alert" class="text-xs leading-relaxed text-rose-700">
                                    {{ $message }}
                                </p>
                            @enderror
                        </div>

                        <div class="rounded-xl border border-amber-200 bg-amber-50/90 px-3.5 py-2.5 text-xs leading-relaxed text-amber-900">
                            <strong>Tautan hilang?</strong> Nomor referensi tidak dapat dipakai membuka laporan. Hubungi pembimbing PKL untuk menerbitkan ulang tautan baru dan hindari mengunggah ulang sebagai pengajuan baru.
                        </div>

                        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <a
                                href="{{ route('submissions.access.create') }}"
                                class="text-center text-xs font-semibold text-slate-600 underline-offset-4 transition hover:text-teal-800 hover:underline sm:text-left"
                            >
                                Buka halaman penuh
                            </a>

                            <div class="flex flex-col-reverse gap-2 sm:flex-row">
                                <button
                                    type="button"
                                    @click="closeAccessModal()"
                                    class="inline-flex min-h-[42px] items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    :disabled="accessSubmitting"
                                    class="inline-flex min-h-[42px] items-center justify-center rounded-xl bg-teal-700 px-5 py-2 text-sm font-semibold text-white shadow-xs transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70"
                                >
                                    <span x-show="!accessSubmitting">Buka Portal Laporan</span>
                                    <span x-show="accessSubmitting" x-cloak style="display: none;">Membuka…</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</body>
</html>