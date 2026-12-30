<x-layouts.public title="Tautan Privat Pengajuan — SIRAPI">
    <div
        class="space-y-6"
        x-data="{
            copied: false,
            copyFailed: false,
            copyLink() {
                const input = this.$refs.portalUrlInput;
                if (!input) return;
                const markDone = () => {
                    this.copyFailed = false;
                    this.copied = true;
                    setTimeout(() => { this.copied = false; }, 2600);
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(input.value).then(markDone).catch(() => this.fallbackCopy(input, markDone));
                } else {
                    this.fallbackCopy(input, markDone);
                }
            },
            fallbackCopy(input, done) {
                input.focus();
                input.select();
                input.setSelectionRange(0, input.value.length);
                try {
                    const ok = document.execCommand('copy');
                    if (ok) { done(); } else { this.copyFailed = true; }
                } catch (e) {
                    this.copyFailed = true;
                }
            }
        }"
    >
        <section class="sirapi-fade-up rounded-2xl border border-emerald-200 bg-emerald-50/90 p-5 shadow-xs sm:p-7">
            <div class="flex items-start gap-3.5">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white shadow-xs">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                    </svg>
                </div>
                <div class="space-y-1">
                    <h1 class="text-xl font-bold tracking-tight text-emerald-950 sm:text-2xl">
                        Laporan Berhasil Diterima
                    </h1>
                    <p class="text-sm leading-relaxed text-emerald-900">
                        Dokumen <strong>{{ $receipt['version_label'] }}</strong> sudah tersimpan secara aman di server sekolah. Status saat ini: <strong>Terunggah (Menunggu Pemeriksaan Otomatis)</strong>.
                    </p>
                </div>
            </div>
        </section>

        <section class="sirapi-fade-up sirapi-delay-1 rounded-2xl border border-amber-300 bg-amber-50 p-5 shadow-xs sm:p-6">
            <div class="flex items-start gap-3">
                <svg class="mt-0.5 h-6 w-6 shrink-0 text-amber-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                </svg>
                <div class="space-y-1">
                    <h2 class="text-base font-bold text-amber-950">Simpan Tautan Privat Anda Sekarang</h2>
                    <p class="text-sm leading-relaxed text-amber-900">
                        Tautan privat di bawah <strong>hanya ditampilkan satu kali di halaman ini</strong>. Tidak ada email atau WhatsApp otomatis yang dikirim. Simpan di bookmark browser atau catatan pribadi Anda, dan jangan bagikan tautan ini kepada orang lain.
                    </p>
                </div>
            </div>
        </section>

        <section class="sirapi-fade-up sirapi-delay-2 space-y-5 rounded-2xl border border-slate-200/90 bg-white p-5 shadow-xs sm:p-7">
            <div>
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Nomor Referensi Pengajuan
                </div>
                <div class="mt-1.5 inline-flex items-center rounded-xl border border-slate-200 bg-slate-50 px-4 py-2 font-mono text-lg font-bold tracking-wider text-slate-900 sm:text-xl">
                    {{ $receipt['reference_number'] }}
                </div>
                <p class="mt-1.5 text-xs text-slate-500">
                    Nomor referensi hanya digunakan untuk identifikasi saat berkonsultasi dengan pembimbing, bukan sebagai kunci akses portal.
                </p>
            </div>

            <div class="border-t border-slate-200 pt-5">
                <label for="portal_url" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Tautan Portal Privat Anda
                </label>
                <div class="mt-2 flex flex-col gap-2.5 sm:flex-row">
                    <input
                        id="portal_url"
                        x-ref="portalUrlInput"
                        type="text"
                        readonly
                        value="{{ $receipt['portal_url'] }}"
                        x-on:focus="$event.target.select()"
                        class="block min-h-[46px] flex-1 rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 font-mono text-xs text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20 sm:text-sm"
                    >
                    <button
                        type="button"
                        x-on:click="copyLink()"
                        class="inline-flex min-h-[46px] shrink-0 items-center justify-center gap-2 rounded-xl px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
                        :class="copied ? 'bg-emerald-700 hover:bg-emerald-800 focus-visible:ring-emerald-600' : 'bg-teal-700 hover:bg-teal-800 focus-visible:ring-teal-600'"
                    >
                        <svg x-show="!copied" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H9.75" />
                        </svg>
                        <svg x-show="copied" x-cloak class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                        </svg>
                        <span x-text="copied ? 'Tautan Disalin' : 'Salin Tautan'">Salin Tautan</span>
                    </button>
                </div>
                <p x-show="copyFailed" x-cloak class="mt-2 text-xs font-medium text-amber-800">
                    Penyalinan otomatis diblokir browser. Silakan sentuh atau blok seluruh tautan di atas lalu salin secara manual.
                </p>
            </div>

            <dl class="grid grid-cols-1 gap-4 border-t border-slate-200 pt-5 text-sm sm:grid-cols-2">
                <div class="rounded-xl bg-slate-50 p-3.5">
                    <dt class="text-xs font-medium text-slate-500">Versi & Nama File</dt>
                    <dd class="mt-1 font-semibold text-slate-900">
                        {{ $receipt['version_label'] }} &bull; {{ $receipt['source_filename'] }}
                    </dd>
                    <dd class="mt-0.5 text-xs text-slate-600">{{ $receipt['file_size'] }}</dd>
                </div>

                <div class="rounded-xl bg-slate-50 p-3.5">
                    <dt class="text-xs font-medium text-slate-500">Acuan Pedoman Terkunci</dt>
                    <dd class="mt-1 font-semibold text-slate-900">Versi {{ $receipt['juknis_version'] }}</dd>
                    <dd class="mt-0.5 text-xs text-slate-600">{{ $receipt['juknis_title'] }}</dd>
                </div>

                <div class="rounded-xl bg-slate-50 p-3.5">
                    <dt class="text-xs font-medium text-slate-500">Waktu Unggah</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ $receipt['uploaded_at'] }} WIB</dd>
                </div>

                <div class="rounded-xl bg-slate-50 p-3.5">
                    <dt class="text-xs font-medium text-slate-500">Status Pemrosesan</dt>
                    <dd class="mt-1">
                        <span class="inline-flex items-center rounded-full bg-slate-200/80 px-2.5 py-0.5 text-xs font-semibold text-slate-800 ring-1 ring-inset ring-slate-300">
                            Terunggah — Menunggu Antrean
                        </span>
                    </dd>
                </div>
            </dl>

            <div class="flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between">
                <a
                    href="{{ route('submissions.create') }}"
                    class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
                >
                    Kembali ke Formulir
                </a>
                <a
                    href="{{ $receipt['portal_url'] }}"
                    rel="noopener noreferrer"
                    class="sirapi-btn-shimmer inline-flex min-h-[46px] items-center justify-center gap-2 rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-900 focus-visible:ring-offset-2"
                >
                    Buka Portal Laporan Privat
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M3 10a.75.75 0 0 1 .75-.75h10.638L10.23 5.29a.75.75 0 1 1 1.04-1.08l5.5 5.25a.75.75 0 0 1 0 1.08l-5.5 5.25a.75.75 0 1 1-1.04-1.08l4.158-3.96H3.75A.75.75 0 0 1 3 10Z" clip-rule="evenodd" />
                    </svg>
                </a>
            </div>
        </section>
    </div>
</x-layouts.public>