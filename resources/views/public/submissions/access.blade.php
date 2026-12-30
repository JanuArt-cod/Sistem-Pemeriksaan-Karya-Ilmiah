<x-layouts.public
    title="Akses Tautan Privat — SIRAPI"
    subtitle="Akses Portal Laporan Siswa"
>
    <div class="space-y-6">
        <section class="sirapi-fade-up rounded-2xl border border-slate-200/90 bg-white p-5 shadow-xs sm:p-7">
            <div class="space-y-2">
                <span class="inline-flex items-center rounded-full bg-teal-50 px-3 py-1 text-xs font-semibold text-teal-800 ring-1 ring-inset ring-teal-200">
                    Tanpa Akun Siswa
                </span>
                <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                    Akses Tautan Privat Laporan
                </h1>
                <p class="max-w-2xl text-sm leading-relaxed text-slate-600">
                    Tempelkan <strong>tautan privat lengkap</strong> atau <strong>token privat</strong> dari pengajuan pertama Anda untuk memantau status pemeriksaan, mengunduh PDF hasil pemeriksaan, atau mengunggah revisi berikutnya.
                </p>
            </div>

            <form
                method="POST"
                action="{{ route('submissions.access.store') }}"
                class="mt-6 space-y-4"
                x-data="{ submitting: false }"
                @submit="submitting = true"
            >
                @csrf

                <div class="space-y-1.5">
                    <label for="access_input" class="block text-sm font-semibold text-slate-800">
                        Tautan Privat atau Token
                    </label>
                    <input
                        id="access_input"
                        name="access_input"
                        type="text"
                        value="{{ old('access_input') }}"
                        required
                        maxlength="500"
                        autocomplete="off"
                        autocapitalize="none"
                        spellcheck="false"
                        placeholder="Tempel tautan .../laporan/TOKEN atau token privat Anda"
                        class="block min-h-[46px] w-full rounded-xl border bg-white px-3.5 py-2.5 font-mono text-sm text-slate-900 shadow-xs transition placeholder:font-sans placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('access_input') ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-600 focus:ring-teal-100' }}"
                        @error('access_input') aria-invalid="true" aria-describedby="access_input_error" @enderror
                    >
                    @error('access_input')
                        <p id="access_input_error" role="alert" class="text-xs leading-relaxed text-rose-700">
                            {{ $message }}
                        </p>
                    @else
                        <p class="text-xs leading-relaxed text-slate-500">
                            Catatan: <strong>nomor referensi</strong> (contoh: <span class="font-mono">PKL-2026-XXXXXXXX</span>) tidak dapat digunakan untuk membuka laporan.
                        </p>
                    @enderror
                </div>

                <div class="flex flex-col gap-3 pt-1 sm:flex-row sm:items-center">
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="sirapi-btn-shimmer inline-flex min-h-[46px] items-center justify-center rounded-xl bg-teal-700 px-6 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70"
                    >
                        <span x-show="!submitting">Buka Portal Laporan</span>
                        <span x-show="submitting" x-cloak style="display: none;">Membuka Portal…</span>
                    </button>

                    <a
                        href="{{ route('home') }}"
                        class="inline-flex min-h-[46px] items-center justify-center rounded-xl border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-teal-300 hover:bg-teal-50 hover:text-teal-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
                    >
                        Kembali ke Beranda
                    </a>
                </div>
            </form>
        </section>

        <section class="sirapi-fade-up sirapi-delay-1 rounded-2xl border border-amber-200 bg-amber-50/90 p-5 shadow-xs sm:p-6">
            <h2 class="text-sm font-bold text-amber-950">Lupa atau kehilangan tautan privat?</h2>
            <p class="mt-1.5 text-sm leading-relaxed text-amber-900">
                <strong>Jangan mengunggah ulang sebagai pengajuan baru</strong> agar tidak terjadi duplikasi data. Hubungi pembimbing PKL Anda dengan menyebutkan nama lengkap, kelas, dan NIS — pembimbing akan menerbitkan ulang tautan privat baru untuk pengajuan Anda yang sudah ada.
            </p>
        </section>
    </div>
</x-layouts.public>