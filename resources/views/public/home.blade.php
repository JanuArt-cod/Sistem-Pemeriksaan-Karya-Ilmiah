<x-layouts.public
    title="SIRAPI — Sistem Revisi Laporan PKL"
    subtitle="Portal Pemeriksaan & Revisi Mandiri"
>
    <style>
        @keyframes sirapiFloat {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-7px); }
        }
        @keyframes sirapiScan {
            0% { top: 8%; opacity: 0; }
            15% { opacity: 0.9; }
            85% { opacity: 0.9; }
            100% { top: 88%; opacity: 0; }
        }
        @keyframes sirapiFlowLine {
            0% { background-position: 0% 50%; }
            100% { background-position: 200% 50%; }
        }
        @keyframes sirapiFadeSlide {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes sirapiPulseRing {
            0% { transform: scale(0.95); opacity: 0.7; }
            70%, 100% { transform: scale(1.45); opacity: 0; }
        }
        .sirapi-hero-grid {
            background-image:
                radial-gradient(circle at 85% 20%, rgba(15, 118, 110, 0.10), transparent 45%),
                radial-gradient(circle at 12% 90%, rgba(16, 185, 129, 0.08), transparent 40%),
                linear-gradient(to right, rgba(148, 163, 184, 0.10) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(148, 163, 184, 0.10) 1px, transparent 1px);
            background-size: 100% 100%, 100% 100%, 28px 28px, 28px 28px;
        }
        .sirapi-float {
            animation: sirapiFloat 5.5s ease-in-out infinite;
        }
        .sirapi-scan-line {
            position: absolute;
            left: 6%;
            right: 6%;
            height: 2px;
            background: linear-gradient(90deg, transparent, #0d9488, #10b981, transparent);
            box-shadow: 0 0 12px rgba(13, 148, 136, 0.55);
            animation: sirapiScan 3.4s ease-in-out infinite;
            pointer-events: none;
        }
        .sirapi-flow-bar {
            background: linear-gradient(90deg, #0f766e, #2dd4bf, #0f766e, #10b981, #0f766e);
            background-size: 200% 100%;
            animation: sirapiFlowLine 4s linear infinite;
        }
        .sirapi-pulse-ring {
            animation: sirapiPulseRing 2s cubic-bezier(0.215, 0.61, 0.355, 1) infinite;
        }
        .sirapi-enter {
            animation: sirapiFadeSlide 0.55s ease-out both;
        }
        .sirapi-enter-1 { animation-delay: 0.08s; }
        .sirapi-enter-2 { animation-delay: 0.16s; }
        .sirapi-enter-3 { animation-delay: 0.24s; }
        @media (prefers-reduced-motion: reduce) {
            .sirapi-float,
            .sirapi-scan-line,
            .sirapi-flow-bar,
            .sirapi-pulse-ring,
            .sirapi-enter {
                animation: none !important;
            }
        }
    </style>

    <div class="space-y-8">
        {{-- HERO SPLIT SECTION --}}
        <section class="sirapi-hero-grid sirapi-enter relative overflow-hidden rounded-3xl border border-slate-200/90 bg-white p-6 shadow-xs sm:p-10">
            <div class="grid grid-cols-1 items-center gap-8 lg:grid-cols-12">
                {{-- Kolom Teks Utama --}}
                <div class="space-y-5 lg:col-span-7">
                    <div class="inline-flex items-center gap-2 rounded-full border border-teal-200 bg-teal-50/90 px-3.5 py-1 text-xs font-semibold text-teal-800">
                        <span class="relative flex h-2 w-2">
                            <span class="sirapi-pulse-ring absolute inline-flex h-full w-full rounded-full bg-teal-500"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-teal-600"></span>
                        </span>
                        Tanpa Login untuk Siswa &bull; Format .docx
                    </div>

                    <h1 class="text-2xl font-extrabold leading-tight tracking-tight text-slate-900 sm:text-4xl">
                        Periksa &amp; Revisi Laporan PKL
                        <span class="text-teal-700">Lebih Rapi &amp; Cepat</span>
                    </h1>

                    <p class="max-w-xl text-sm leading-relaxed text-slate-600 sm:text-base">
                        Unggah laporan PKL Anda sekali, sistem akan memeriksa format serta ketentuan pedoman secara otomatis, menerbitkan laporan PDF temuan terpisah, dan menjaga seluruh riwayat revisi dalam satu tautan privat.
                    </p>

                    <div class="flex flex-col gap-3 pt-1 sm:flex-row sm:items-center">
                        <a
                            href="{{ route('submissions.create') }}"
                            class="sirapi-btn-shimmer group inline-flex min-h-[48px] items-center justify-center gap-2 rounded-xl bg-teal-700 px-6 py-3 text-sm font-semibold text-white shadow-sm transition duration-200 hover:-translate-y-0.5 hover:bg-teal-800 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2"
                        >
                            <span>Kirim Laporan PKL</span>
                            <svg class="h-4 w-4 shrink-0 transition-transform duration-200 group-hover:translate-x-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                            </svg>
                        </a>
                        <a
                        href="{{ route('submissions.access.create') }}"
                        @click.prevent="$dispatch('open-access-modal')"
                        aria-haspopup="dialog"
                        class="inline-flex min-h-[46px] items-center justify-center rounded-xl border border-teal-300 bg-teal-50 px-5 py-2.5 text-sm font-semibold text-teal-900 transition hover:bg-teal-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
                        >
                            Akses Tautan Privat
                        </a>
                    </div>

                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 pt-2 text-xs text-slate-500">
                        <span class="inline-flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                            </svg>
                            Maks. 20 MB per file
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                            </svg>
                            DOCX asli tidak diubah
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                            </svg>
                            Tautan privat aman
                        </span>
                    </div>
                </div>

                {{-- Kolom Pratinjau Animasi Pemeriksaan --}}
                <div class="lg:col-span-5">
                    <div class="sirapi-float relative mx-auto max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-lg shadow-slate-200/70">
                        <div class="sirapi-scan-line rounded-full" aria-hidden="true"></div>

                        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                            <div class="flex items-center gap-2.5">
                                <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-teal-50 text-teal-700">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                    </svg>
                                </div>
                                <div>
                                    <p class="font-mono text-[11px] font-bold text-slate-500">PKL-2026-CONTOH</p>
                                    <p class="text-xs font-bold text-slate-900">Laporan Pemeriksaan PDF #1</p>
                                </div>
                            </div>
                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800">
                                Selesai
                            </span>
                        </div>

                        <div class="mt-4 space-y-2.5">
                            <div class="rounded-xl border border-rose-200 bg-rose-50/80 p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="rounded bg-slate-900 px-1.5 py-0.5 font-mono text-[10px] font-bold text-white">R01</span>
                                    <span class="text-[10px] font-semibold text-rose-700">Wajib Diperbaiki</span>
                                </div>
                                <p class="mt-1.5 text-[11px] leading-snug text-slate-700">
                                    Cek kesesuaian jenis font &amp; ukuran pada bagian <strong>COVER / P001</strong>.
                                </p>
                            </div>

                            <div class="rounded-xl border border-amber-200 bg-amber-50/80 p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="rounded bg-slate-900 px-1.5 py-0.5 font-mono text-[10px] font-bold text-white">R02</span>
                                    <span class="text-[10px] font-semibold text-amber-800">Perlu Diperhatikan</span>
                                </div>
                                <p class="mt-1.5 text-[11px] leading-snug text-slate-700">
                                    Periksa penulisan subbab dan kerapian paragraf pada <strong>BAB I</strong>.
                                </p>
                            </div>

                            <div class="flex items-center justify-between rounded-xl border border-teal-100 bg-teal-50/60 px-3 py-2">
                                <span class="text-[11px] font-medium text-teal-900">PDF siap diunduh di portal privat</span>
                                <span class="text-[11px] font-bold text-teal-700">V1 &rarr; V2</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- WORKFLOW INTERAKTIF 4 LANGKAH --}}
        <section
            class="sirapi-enter sirapi-enter-1 rounded-3xl border border-slate-200/90 bg-white p-6 shadow-xs sm:p-8"
            x-data="{
                active: 0,
                timer: null,
                steps: [
                    {
                        num: '01',
                        title: 'Unggah Laporan (.docx)',
                        short: 'Isi data & kirim file',
                        detail: 'Isi nama lengkap, kelas, NIS, tempat PKL, dan nomor WhatsApp, lalu unggah file laporan .docx (maks. 20 MB). Versi juknis aktif otomatis dikunci untuk seluruh revisi Anda.',
                        badge: 'Tanpa Akun',
                    },
                    {
                        num: '02',
                        title: 'Pemeriksaan Otomatis',
                        short: 'Cek format & pedoman',
                        detail: 'Sistem mengekstrak struktur dokumen lalu membandingkannya dengan aturan juknis yang terkunci. File DOCX asli Anda tetap utuh dan tidak pernah diubah.',
                        badge: 'Berjalan di Latar',
                    },
                    {
                        num: '03',
                        title: 'Unduh PDF Temuan',
                        short: 'Kode R01, R02, dst.',
                        detail: 'Setelah pemeriksaan selesai, PDF hasil pemeriksaan terpisah langsung tersedia di tautan privat Anda—tanpa menunggu ACC pembimbing—lengkap dengan lokasi dan saran perbaikan.',
                        badge: 'Otomatis Tersedia',
                    },
                    {
                        num: '04',
                        title: 'Revisi di Tautan Privat',
                        short: 'Unggah V2, V3, dst.',
                        detail: 'Perbaiki dokumen sesuai temuan lalu unggah ulang di tautan privat yang sama. Semua versi tersimpan rapi hingga pembimbing menyetujui dan mengunci laporan akhir.',
                        badge: 'Riwayat Tersimpan',
                    }
                ],
                selectStep(index) {
                    this.active = index;
                    this.restart();
                },
                restart() {
                    if (this.timer) clearInterval(this.timer);
                    this.timer = setInterval(() => {
                        this.active = (this.active + 1) % this.steps.length;
                    }, 4500);
                }
            }"
            x-init="restart()"
            @mouseenter="if (timer) clearInterval(timer)"
            @mouseleave="restart()"
        >
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 class="text-lg font-bold tracking-tight text-slate-900 sm:text-xl">
                        Alur Pemeriksaan &amp; Revisi
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-600 sm:text-sm">
                        Klik salah satu langkah di bawah untuk melihat ringkasan prosesnya.
                    </p>
                </div>
                <span class="inline-flex w-fit items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-[11px] font-semibold text-slate-600">
                    Langkah <span class="text-teal-700" x-text="steps[active].num">01</span> / 04
                </span>
            </div>

            {{-- Garis penghubung progres animasi (desktop) --}}
            <div class="relative mt-7">
                <div class="pointer-events-none absolute left-[12.5%] right-[12.5%] top-6 hidden h-1 overflow-hidden rounded-full bg-slate-100 md:block" aria-hidden="true">
                    <div
                        class="sirapi-flow-bar h-full rounded-full transition-all duration-500 ease-out"
                        :style="'width: ' + ((active / (steps.length - 1)) * 100) + '%'"
                    ></div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-4">
                    <template x-for="(step, idx) in steps" :key="step.num">
                        <button
                            type="button"
                            @click="selectStep(idx)"
                            class="group relative flex flex-col items-start rounded-2xl border p-4 text-left transition-all duration-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 md:items-center md:text-center"
                            :class="active === idx
                                ? 'border-teal-500 bg-teal-50/70 shadow-sm -translate-y-0.5'
                                : 'border-slate-200 bg-white hover:border-teal-300 hover:bg-slate-50'"
                        >
                            <div
                                class="relative z-10 flex h-12 w-12 items-center justify-center rounded-2xl text-sm font-extrabold transition-all duration-300"
                                :class="active === idx
                                    ? 'bg-teal-700 text-white shadow-md shadow-teal-700/25 scale-105'
                                    : (idx < active
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : 'bg-slate-100 text-slate-600 group-hover:bg-teal-100 group-hover:text-teal-800')"
                                x-text="step.num"
                            ></div>
                            <h3 class="mt-3 text-sm font-bold text-slate-900" x-text="step.title"></h3>
                            <p class="mt-0.5 text-xs text-slate-500" x-text="step.short"></p>
                        </button>
                    </template>
                </div>
            </div>

            {{-- Detail Langkah Aktif --}}
            <div class="mt-5 rounded-2xl border border-teal-200/80 bg-gradient-to-r from-teal-50/80 via-white to-emerald-50/60 p-4 sm:p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="rounded-md bg-teal-700 px-2 py-0.5 font-mono text-[11px] font-bold text-white"
                                x-text="'Langkah ' + steps[active].num"
                            ></span>
                            <span
                                class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-teal-800 ring-1 ring-inset ring-teal-200"
                                x-text="steps[active].badge"
                            ></span>
                        </div>
                        <p class="text-sm font-bold text-slate-900" x-text="steps[active].title"></p>
                        <p class="max-w-3xl text-xs leading-relaxed text-slate-600 sm:text-sm" x-text="steps[active].detail"></p>
                    </div>
                    <a
                        href="{{ route('submissions.create') }}"
                        class="inline-flex shrink-0 items-center justify-center rounded-xl border border-teal-300 bg-white px-4 py-2 text-xs font-semibold text-teal-800 transition hover:bg-teal-700 hover:text-white"
                    >
                        Mulai Sekarang &rarr;
                    </a>
                </div>
            </div>
        </section>

        {{-- ARTI PENANDA TEMUAN --}}
        <section class="sirapi-enter sirapi-enter-2 grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="flex items-start gap-3 rounded-2xl border border-rose-200/90 bg-white p-4 shadow-xs transition duration-200 hover:-translate-y-0.5 hover:shadow-sm">
                <span class="mt-1 h-3 w-3 shrink-0 rounded-full bg-rose-500 ring-4 ring-rose-100" aria-hidden="true"></span>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Wajib Diperbaiki (Merah)</h3>
                    <p class="mt-1 text-xs leading-relaxed text-slate-600">
                        Ketidaksesuaian utama terhadap aturan pedoman yang perlu segera Anda revisi sebelum unggah ulang.
                    </p>
                </div>
            </div>

            <div class="flex items-start gap-3 rounded-2xl border border-amber-200/90 bg-white p-4 shadow-xs transition duration-200 hover:-translate-y-0.5 hover:shadow-sm">
                <span class="mt-1 h-3 w-3 shrink-0 rounded-full bg-amber-400 ring-4 ring-amber-100" aria-hidden="true"></span>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Perlu Diperhatikan (Kuning)</h3>
                    <p class="mt-1 text-xs leading-relaxed text-slate-600">
                        Saran kerapian, struktur, atau bahasa untuk meningkatkan kualitas laporan sebelum penilaian.
                    </p>
                </div>
            </div>

            <div class="flex items-start gap-3 rounded-2xl border border-emerald-200/90 bg-white p-4 shadow-xs transition duration-200 hover:-translate-y-0.5 hover:shadow-sm">
                <span class="mt-1 h-3 w-3 shrink-0 rounded-full bg-emerald-500 ring-4 ring-emerald-100" aria-hidden="true"></span>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Disetujui &amp; Dikunci</h3>
                    <p class="mt-1 text-xs leading-relaxed text-slate-600">
                        Setelah pembimbing menyetujui laporan, unggahan revisi dikunci namun riwayat file tetap bisa diunduh.
                    </p>
                </div>
            </div>
        </section>

        <div class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white/80 px-4 py-3 text-xs leading-relaxed text-slate-600 sm:flex-row sm:items-center sm:justify-between">
            <p>
                <strong>Sudah pernah mengirim laporan?</strong> Buka kembali dari pengajuan pertama Anda agar tidak terjadi pengajuan ganda.
            </p>
            <a
                href="{{ route('submissions.access.create') }}"
                @click.prevent="$dispatch('open-access-modal')"
                aria-haspopup="dialog"
                class="w-fit shrink-0 font-semibold text-teal-800 underline underline-offset-4 transition hover:text-teal-950"
            >
                Buka Tautan Privat
            </a>
        </div>
    </div>
</x-layouts.public>