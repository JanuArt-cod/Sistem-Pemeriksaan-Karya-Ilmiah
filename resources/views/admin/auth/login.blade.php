<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f172a">
    <title>Login Pembimbing — SIRAPI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh overflow-x-clip bg-slate-950 font-sans text-slate-900 antialiased lg:bg-slate-50">
    <div class="relative grid min-h-dvh w-full lg:grid-cols-12">

        {{-- Panel Showcase Desktop (kiri) --}}
        <section
            class="relative hidden overflow-hidden bg-slate-950 px-10 py-10 text-white lg:col-span-6 lg:flex lg:flex-col lg:justify-between xl:col-span-7 xl:px-14"
            aria-label="Informasi sistem SIRAPI"
        >
            {{-- Latar belakang aurora & dot grid bergerak --}}
            <div class="sirapi-dot-grid pointer-events-none absolute inset-0 opacity-60" aria-hidden="true"></div>
            <div
                class="sirapi-orb pointer-events-none absolute -top-24 -left-20 h-96 w-96 rounded-full bg-teal-500/30 blur-3xl"
                aria-hidden="true"
            ></div>
            <div
                class="sirapi-orb-slow pointer-events-none absolute right-0 -bottom-28 h-[28rem] w-[28rem] rounded-full bg-cyan-500/20 blur-3xl"
                aria-hidden="true"
            ></div>
            <div
                class="sirapi-orb pointer-events-none absolute top-1/2 left-1/3 h-64 w-64 rounded-full bg-emerald-500/15 blur-3xl"
                style="animation-delay: -6s;"
                aria-hidden="true"
            ></div>

            {{-- Identitas Brand --}}
            <div class="sirapi-fade-up relative z-10 flex items-center gap-3.5">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-linear-to-br from-teal-400 to-cyan-600 shadow-lg shadow-teal-500/25 ring-1 ring-white/25">
                    <svg class="h-6 w-6 text-slate-950" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 2v6h6" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 15 2 2 4-4" />
                    </svg>
                </div>
                <div>
                    <p class="text-lg font-semibold tracking-tight text-white">SIRAPI</p>
                    <p class="text-xs text-teal-200/80">Sistem Pemeriksaan Laporan PKL</p>
                </div>
            </div>

            {{-- Copywriting Utama & Ilustrasi Mengambang --}}
            <div class="relative z-10 my-10 max-w-xl">
                <div class="sirapi-fade-up sirapi-delay-1 inline-flex items-center gap-2 rounded-full border border-teal-400/25 bg-teal-500/10 px-3.5 py-1.5 text-xs font-medium text-teal-200 backdrop-blur-md">
                    <span class="relative flex h-2 w-2" aria-hidden="true">
                        <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-teal-300 opacity-75"></span>
                        <span class="relative inline-flex h-2 w-2 rounded-full bg-teal-400"></span>
                    </span>
                    Sistem Revisi Laporan PKL
                </div>

                <h2 class="sirapi-fade-up sirapi-delay-2 mt-5 text-3xl font-semibold leading-tight tracking-tight text-white xl:text-4xl">
                    Pantau revisi laporan PKL lebih rapi, terukur, dan aman.
                </h2>

                <p class="sirapi-fade-up sirapi-delay-3 mt-4 text-sm leading-relaxed text-slate-300 xl:text-base">
                    Pemeriksaan struktur, format, dan rubrik laporan berbasis juknis sekolah—lengkap dengan riwayat versi dokumen dan laporan PDF terpisah.
                </p>

                {{-- Kartu Ilustrasi Alur Pemeriksaan (bukan data statistik nyata) --}}
                <div class="sirapi-fade-up sirapi-delay-4 relative mt-8 max-w-md">
                    <div class="sirapi-float relative overflow-hidden rounded-2xl border border-white/10 bg-slate-900/75 p-4 shadow-2xl shadow-slate-950/60 backdrop-blur-xl">
                        <div class="sirapi-scan-beam" aria-hidden="true"></div>

                        <div class="flex items-center justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-teal-500/15 text-teal-300 ring-1 ring-inset ring-teal-400/25">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 2v6h6M8 13h8M8 17h5" />
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-white">Laporan_PKL_Draft.docx</p>
                                    <p class="text-[11px] text-slate-400">Ilustrasi alur pemeriksaan &middot; Versi juknis terkunci</p>
                                </div>
                            </div>
                            <span class="shrink-0 rounded-full bg-teal-500/15 px-2.5 py-0.5 text-[11px] font-medium text-teal-300 ring-1 ring-inset ring-teal-400/30">
                                Privat
                            </span>
                        </div>

                        <div class="mt-4 h-1.5 w-full overflow-hidden rounded-full bg-slate-800">
                            <div class="sirapi-progress-bar h-full w-full rounded-full bg-linear-to-r from-teal-400 via-cyan-400 to-emerald-400"></div>
                        </div>

                        <div class="mt-4 space-y-2">
                            <div class="flex items-center justify-between rounded-xl border border-rose-400/20 bg-rose-500/10 px-3 py-2">
                                <div class="flex items-center gap-2.5">
                                    <span class="rounded-md bg-rose-500/25 px-1.5 py-0.5 text-[11px] font-semibold text-rose-200">R01</span>
                                    <span class="text-xs text-rose-100">BAB II &middot; Visi dan Misi</span>
                                </div>
                                <span class="text-[11px] font-medium text-rose-200">Perlu diperbaiki</span>
                            </div>

                            <div class="flex items-center justify-between rounded-xl border border-amber-400/20 bg-amber-500/10 px-3 py-2">
                                <div class="flex items-center gap-2.5">
                                    <span class="rounded-md bg-amber-500/25 px-1.5 py-0.5 text-[11px] font-semibold text-amber-200">R02</span>
                                    <span class="text-xs text-amber-100">Format &amp; Margin Halaman</span>
                                </div>
                                <span class="text-[11px] font-medium text-amber-200">Perlu diperhatikan</span>
                            </div>
                        </div>
                    </div>

                    {{-- Badge mengambang sekunder --}}
                    <div class="sirapi-float-delayed absolute -right-5 -bottom-5 flex items-center gap-2.5 rounded-xl border border-white/15 bg-slate-900/90 px-3.5 py-2.5 shadow-xl shadow-slate-950/60 backdrop-blur-lg">
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-500/20 text-emerald-300">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 4v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V7l7-4z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-white">Penyimpanan Privat</p>
                            <p class="text-[11px] text-slate-400">PDF terpisah &amp; terotorisasi</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Ringkasan Keamanan Bawah --}}
            <div class="sirapi-fade-up sirapi-delay-5 relative z-10 flex flex-wrap items-center gap-x-6 gap-y-2 border-t border-white/10 pt-5 text-xs text-slate-400">
                <span class="inline-flex items-center gap-1.5">
                    <svg class="h-3.5 w-3.5 text-teal-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2zm10-10V7a4 4 0 0 0-8 0v4h8z" />
                    </svg>
                    Sesi terenkripsi
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <svg class="h-3.5 w-3.5 text-teal-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 1 1-18 0 9 9 0 0 1 18 0z" />
                    </svg>
                    Satu akun pembimbing
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <svg class="h-3.5 w-3.5 text-teal-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0z" />
                    </svg>
                    Proteksi batas login
                </span>
            </div>
        </section>

        {{-- Panel Form Login (kanan di desktop, layar penuh responsif di smartphone) --}}
        <main class="relative flex min-h-dvh flex-col items-center justify-center overflow-hidden px-4 py-8 sm:px-6 lg:col-span-6 lg:bg-slate-50 lg:px-10 xl:col-span-5">
            {{-- Latar belakang ambient mobile & tablet --}}
            <div class="sirapi-dot-grid pointer-events-none absolute inset-0 opacity-45 lg:hidden" aria-hidden="true"></div>
            <div class="sirapi-orb pointer-events-none absolute -top-16 -right-16 h-64 w-64 rounded-full bg-teal-500/25 blur-3xl lg:hidden" aria-hidden="true"></div>
            <div class="sirapi-orb-slow pointer-events-none absolute -bottom-20 -left-16 h-72 w-72 rounded-full bg-cyan-500/20 blur-3xl lg:hidden" aria-hidden="true"></div>

            {{-- Aksen dot-grid halus khusus latar terang desktop --}}
            <div class="sirapi-dot-grid-light pointer-events-none absolute inset-0 hidden opacity-70 lg:block" aria-hidden="true"></div>

            {{-- Header Brand Ringkas untuk Smartphone & Tablet --}}
            <div class="sirapi-fade-up relative z-10 mb-5 flex w-full max-w-md items-center justify-between px-1 lg:hidden">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-linear-to-br from-teal-400 to-cyan-600 shadow-lg shadow-teal-500/25 ring-1 ring-white/25">
                        <svg class="h-5 w-5 text-slate-950" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 2v6h6" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="m9 15 2 2 4-4" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-base font-semibold leading-tight tracking-tight text-white">SIRAPI</p>
                        <p class="text-xs text-teal-200/80">Sistem Pemeriksaan Laporan PKL</p>
                    </div>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-teal-400/30 bg-teal-500/15 px-2.5 py-1 text-[11px] font-medium text-teal-200 backdrop-blur-md">
                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-teal-300" aria-hidden="true"></span>
                    Pembimbing
                </span>
            </div>

            {{-- Kartu Form Login --}}
            <div class="sirapi-scale-in relative z-10 w-full max-w-md rounded-3xl border border-white/20 bg-white/95 p-6 shadow-2xl shadow-slate-950/35 backdrop-blur-xl sm:p-8 lg:border-slate-200/90 lg:bg-white/95 lg:shadow-xl lg:shadow-slate-900/5">
                <div class="sirapi-fade-up sirapi-delay-1">
                    <div class="inline-flex items-center gap-2 rounded-full bg-teal-50 px-3 py-1 text-xs font-semibold text-teal-800 ring-1 ring-inset ring-teal-200/80">
                        <span class="relative flex h-2 w-2" aria-hidden="true">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-teal-500 opacity-50"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-teal-600"></span>
                        </span>
                        Panel Admin Pembimbing
                    </div>
                    <h1 class="mt-3.5 text-2xl font-semibold tracking-tight text-slate-900">
                        Masuk ke Dashboard
                    </h1>
                    <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                        Gunakan akun pembimbing PKL untuk mengelola juknis dan meninjau pengajuan laporan.
                    </p>
                </div>

                <div class="{{ $errors->any() ? 'sirapi-shake' : '' }}">
                    @if (session('status'))
                        <div
                            role="status"
                            class="sirapi-fade-up mt-5 flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-sm text-emerald-900"
                        >
                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 1 1-18 0 9 9 0 0 1 18 0z" />
                            </svg>
                            <span>{{ session('status') }}</span>
                        </div>
                    @endif

                    <form
                        method="POST"
                        action="{{ route('admin.login.store') }}"
                        class="mt-6 space-y-4"
                        x-data="{
                            showPassword: false,
                            capsLock: false,
                            isSubmitting: false
                        }"
                        @pageshow.window="isSubmitting = false"
                        @submit="if (isSubmitting) { $event.preventDefault(); return; } if ($el.checkValidity()) { isSubmitting = true; }"
                    >
                        @csrf

                        {{-- Email --}}
                        <div class="sirapi-fade-up sirapi-delay-2">
                            <label for="email" class="block text-sm font-medium text-slate-800">
                                Email
                            </label>
                            <div class="group relative mt-1.5">
                                <span
                                    class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 transition-colors duration-200 group-focus-within:text-teal-700"
                                    aria-hidden="true"
                                >
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 0 0 2.22 0L21 8" />
                                        <rect width="18" height="14" x="3" y="5" rx="2" />
                                    </svg>
                                </span>
                                <input
                                    id="email"
                                    name="email"
                                    type="email"
                                    inputmode="email"
                                    autocapitalize="none"
                                    spellcheck="false"
                                    value="{{ old('email') }}"
                                    autocomplete="username"
                                    required
                                    autofocus
                                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                                    class="block h-12 w-full rounded-xl border bg-slate-50/70 py-2.5 pl-11 pr-3.5 text-base text-slate-900 shadow-xs transition duration-200 placeholder:text-slate-400 hover:bg-white focus:bg-white focus:outline-none focus:ring-4 sm:h-11 sm:text-sm {{ $errors->has('email') ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-slate-300/90 focus:border-teal-600 focus:ring-teal-500/15' }}"
                                    placeholder="pembimbing@sekolah.sch.id"
                                >
                            </div>
                            @error('email')
                                <p id="email-error" role="alert" class="mt-2 flex items-start gap-1.5 text-sm text-rose-700">
                                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01" />
                                    </svg>
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

                        {{-- Kata sandi --}}
                        <div class="sirapi-fade-up sirapi-delay-3">
                            <label for="password" class="block text-sm font-medium text-slate-800">
                                Kata sandi
                            </label>
                            <div class="group relative mt-1.5">
                                <span
                                    class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 transition-colors duration-200 group-focus-within:text-teal-700"
                                    aria-hidden="true"
                                >
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <rect width="14" height="10" x="5" y="11" rx="2" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 11V7a4 4 0 0 1 8 0v4" />
                                    </svg>
                                </span>
                                <input
                                    id="password"
                                    name="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    autocomplete="current-password"
                                    required
                                    @keydown="capsLock = $event.getModifierState && $event.getModifierState('CapsLock')"
                                    @keyup="capsLock = $event.getModifierState && $event.getModifierState('CapsLock')"
                                    @blur="capsLock = false"
                                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                                    class="block h-12 w-full rounded-xl border bg-slate-50/70 py-2.5 pl-11 pr-12 text-base text-slate-900 shadow-xs transition duration-200 placeholder:text-slate-400 hover:bg-white focus:bg-white focus:outline-none focus:ring-4 sm:h-11 sm:text-sm {{ $errors->has('password') ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-slate-300/90 focus:border-teal-600 focus:ring-teal-500/15' }}"
                                    placeholder="Masukkan kata sandi"
                                >
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    :aria-pressed="showPassword.toString()"
                                    :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
                                    class="absolute inset-y-0 right-0 flex w-12 items-center justify-center rounded-r-xl text-slate-500 transition-colors duration-200 hover:text-teal-700 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-teal-600 sm:w-11"
                                >
                                    <svg x-show="!showPassword" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                    <svg x-show="showPassword" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.88 9.88A3 3 0 1 0 14.12 14.12" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m2 2 20 20" />
                                    </svg>
                                </button>
                            </div>

                            <p
                                x-show="capsLock"
                                x-cloak
                                x-transition.opacity.duration.200ms
                                class="mt-1.5 inline-flex items-center gap-1.5 text-xs font-medium text-amber-700"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                                </svg>
                                Caps Lock sedang aktif.
                            </p>

                            @error('password')
                                <p id="password-error" role="alert" class="mt-2 flex items-start gap-1.5 text-sm text-rose-700">
                                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01" />
                                    </svg>
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

                        {{-- Ingat Sesi --}}
                        <div class="sirapi-fade-up sirapi-delay-4 flex items-center justify-between pt-0.5">
                            <label for="remember" class="inline-flex min-h-10 cursor-pointer items-center gap-2.5 text-sm text-slate-700 select-none">
                                <input
                                    id="remember"
                                    name="remember"
                                    type="checkbox"
                                    value="1"
                                    {{ old('remember') ? 'checked' : '' }}
                                    class="h-4 w-4 rounded border-slate-300 text-teal-700 transition focus:ring-teal-600"
                                >
                                <span>Ingat sesi di perangkat ini</span>
                            </label>
                        </div>

                        {{-- Tombol Submit dengan Shimmer & Loading State --}}
                        <div class="sirapi-fade-up sirapi-delay-4 pt-1">
                            <button
                                type="submit"
                                :aria-disabled="isSubmitting.toString()"
                                :class="isSubmitting ? 'pointer-events-none opacity-85' : 'hover:-translate-y-0.5 hover:shadow-xl hover:shadow-teal-700/30 active:translate-y-0 active:scale-[0.985]'"
                                class="sirapi-btn-shimmer flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-linear-to-r from-teal-700 via-teal-600 to-cyan-700 px-5 text-sm font-semibold text-white shadow-lg shadow-teal-700/25 transition duration-200 focus:outline-none focus:ring-4 focus:ring-teal-500/30 sm:h-11"
                            >
                                <svg
                                    x-show="isSubmitting"
                                    x-cloak
                                    class="h-4 w-4 animate-spin text-white"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    aria-hidden="true"
                                >
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"></path>
                                </svg>
                                <span x-text="isSubmitting ? 'Memverifikasi...' : 'Masuk'">Masuk</span>
                                <svg
                                    x-show="!isSubmitting"
                                    class="h-4 w-4 transition-transform duration-200"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    aria-hidden="true"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6" />
                                </svg>
                            </button>
                        </div>
                    </form>
                </div>

                <p class="sirapi-fade-up sirapi-delay-5 mt-6 border-t border-slate-100 pt-4 text-xs leading-relaxed text-slate-500">
                    Halaman ini khusus untuk pembimbing PKL. Siswa tidak memerlukan akun login untuk mengunggah laporan maupun mengunduh hasil pemeriksaan.
                </p>
            </div>

            {{-- Footer kecil mobile --}}
            <p class="sirapi-fade-up sirapi-delay-5 relative z-10 mt-5 text-center text-[11px] text-slate-400 lg:text-slate-500">
                SIRAPI &middot; Sistem Informasi Revisi Laporan PKL
            </p>
        </main>
    </div>
</body>
</html>