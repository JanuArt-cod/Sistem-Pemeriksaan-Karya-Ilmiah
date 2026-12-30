@php
    $draftLines = [
        "Halo {$issued['student_name']} ({$issued['class_name']}),",
        '',
        "Berikut tautan privat terbaru untuk pengajuan laporan PKL {$issued['reference_number']} (sudah memiliki {$issued['versions_count']} versi tersimpan).",
        'Tautan lama sudah dinonaktifkan demi keamanan.',
        '',
        'Tautan portal privat:',
        $issued['portal_url'],
        '',
        'Token privat (jika perlu dimasukkan manual):',
        $issued['plain_token'],
        '',
        "Atau buka melalui halaman akses: {$issued['access_page_url']}",
        '',
        'Mohon simpan tautan ini dan JANGAN mengunggah ulang sebagai pengajuan baru. Lanjutkan unggah revisi melalui tautan di atas.',
    ];
    $draftMessage = implode("\n", $draftLines);
@endphp

<section
    class="mb-6 rounded-xl border-2 border-teal-400 bg-teal-50/80 p-5 shadow-xs sm:p-6"
    aria-labelledby="issued-access-link-heading"
    x-data="{
        copiedKey: null,
        copyFailedKey: null,
        async copyText(text, key) {
            this.copiedKey = null;
            this.copyFailedKey = null;
            if (!text) return;
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const helper = document.createElement('textarea');
                    helper.value = text;
                    helper.setAttribute('readonly', '');
                    helper.style.position = 'fixed';
                    helper.style.opacity = '0';
                    document.body.appendChild(helper);
                    helper.focus();
                    helper.select();
                    const ok = document.execCommand('copy');
                    document.body.removeChild(helper);
                    if (!ok) throw new Error('copy-failed');
                }
                this.copiedKey = key;
                setTimeout(() => {
                    if (this.copiedKey === key) this.copiedKey = null;
                }, 2500);
            } catch (e) {
                this.copyFailedKey = key;
            }
        }
    }"
>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full bg-teal-700 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-white">
                    Tampil Satu Kali
                </span>
                <span class="font-mono text-xs font-semibold text-teal-900">
                    {{ $issued['reference_number'] }}
                </span>
                <span class="text-xs text-teal-800">
                    &middot; Diterbitkan {{ $issued['issued_at'] }}
                </span>
            </div>
            <h2 id="issued-access-link-heading" class="text-base font-bold text-slate-900">
                Tautan Privat Baru Siap Disalin untuk {{ $issued['student_name'] }}
            </h2>
            <p class="text-sm text-slate-700">
                Kelas <strong>{{ $issued['class_name'] }}</strong> &middot; NIS <span class="font-mono">{{ $issued['nis'] }}</span> &middot; {{ $issued['versions_count'] }} versi tersimpan.
                <strong>Salin sekarang:</strong> setelah halaman ini dimuat ulang atau ditutup, token asli tidak dapat ditampilkan kembali karena hanya hash-nya yang disimpan di server.
            </p>
        </div>

        <a
            href="{{ route('admin.submissions.show', $issued['submission_id']) }}"
            class="inline-flex shrink-0 items-center justify-center rounded-lg border border-teal-300 bg-white px-3 py-1.5 text-xs font-semibold text-teal-900 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
        >
            Lihat Detail Pengajuan
        </a>
    </div>

    <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
        {{-- Tautan Lengkap --}}
        <div>
            <label for="issued-portal-url" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">
                Tautan Portal Privat Lengkap
            </label>
            <div class="mt-1.5 flex flex-col gap-2 sm:flex-row">
                <input
                    id="issued-portal-url"
                    x-ref="portalUrlInput"
                    type="text"
                    readonly
                    value="{{ $issued['portal_url'] }}"
                    @focus="$el.select()"
                    class="block min-w-0 flex-1 rounded-lg border border-teal-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
                <button
                    type="button"
                    @click="copyText($refs.portalUrlInput.value, 'url')"
                    class="inline-flex shrink-0 items-center justify-center rounded-lg bg-teal-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                >
                    <span x-show="copiedKey !== 'url'">Salin Tautan</span>
                    <span x-show="copiedKey === 'url'" x-cloak>Tersalin!</span>
                </button>
            </div>
            <p x-show="copyFailedKey === 'url'" x-cloak class="mt-1 text-xs text-rose-700">
                Gagal menyalin otomatis. Pilih teks di kotak lalu tekan Ctrl+C.
            </p>
        </div>

        {{-- Token Saja --}}
        <div>
            <label for="issued-plain-token" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">
                Token Privat Saja
            </label>
            <div class="mt-1.5 flex flex-col gap-2 sm:flex-row">
                <input
                    id="issued-plain-token"
                    x-ref="plainTokenInput"
                    type="text"
                    readonly
                    value="{{ $issued['plain_token'] }}"
                    @focus="$el.select()"
                    class="block min-w-0 flex-1 rounded-lg border border-teal-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
                <button
                    type="button"
                    @click="copyText($refs.plainTokenInput.value, 'token')"
                    class="inline-flex shrink-0 items-center justify-center rounded-lg border border-teal-700 bg-white px-3.5 py-2 text-xs font-semibold text-teal-800 hover:bg-teal-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
                >
                    <span x-show="copiedKey !== 'token'">Salin Token</span>
                    <span x-show="copiedKey === 'token'" x-cloak>Tersalin!</span>
                </button>
            </div>
            <p x-show="copyFailedKey === 'token'" x-cloak class="mt-1 text-xs text-rose-700">
                Gagal menyalin otomatis. Pilih teks di kotak lalu tekan Ctrl+C.
            </p>
        </div>
    </div>

    {{-- Draf Pesan Manual --}}
    <div class="mt-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <label for="issued-draft-message" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">
                Draf Pesan Manual untuk Dikirim ke Siswa
            </label>
            <button
                type="button"
                @click="copyText($refs.draftMessageInput.value, 'draft')"
                class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600"
            >
                <span x-show="copiedKey !== 'draft'">Salin Draf Pesan</span>
                <span x-show="copiedKey === 'draft'" x-cloak>Draf Tersalin!</span>
            </button>
        </div>
        <textarea
            id="issued-draft-message"
            x-ref="draftMessageInput"
            rows="6"
            readonly
            @focus="$el.select()"
            class="mt-1.5 block w-full rounded-lg border border-teal-300 bg-white px-3 py-2 text-xs leading-relaxed text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
        >{{ $draftMessage }}</textarea>
        <p x-show="copyFailedKey === 'draft'" x-cloak class="mt-1 text-xs text-rose-700">
            Gagal menyalin otomatis. Pilih teks draf di atas lalu tekan Ctrl+C.
        </p>
        <p class="mt-2 text-xs text-slate-600">
            Kirimkan secara manual kepada siswa yang telah terverifikasi identitasnya (nama, kelas, dan NIS). Tautan lama milik <strong>{{ $issued['reference_number'] }}</strong> langsung tidak berlaku.
        </p>
    </div>
</section>