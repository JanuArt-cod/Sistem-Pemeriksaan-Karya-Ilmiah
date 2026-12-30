<x-layouts.public title="Pengajuan Laporan PKL — SIRAPI">
    <div class="space-y-6">
        <section class="sirapi-fade-up rounded-2xl border border-slate-200/90 bg-white p-5 shadow-xs sm:p-7">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="space-y-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-teal-50 px-3 py-1 text-xs font-semibold text-teal-800 ring-1 ring-inset ring-teal-200">
                        Tanpa Akun Siswa
                    </span>
                    <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                        Pengajuan Laporan PKL
                    </h1>
                    <p class="max-w-2xl text-sm leading-relaxed text-slate-600">
                        Unggah laporan Anda dalam format <strong>.docx</strong> (maksimal <strong>20 MB</strong>). Setelah terkirim, Anda akan menerima nomor referensi dan <strong>tautan privat</strong> untuk memantau status serta mengunggah revisi berikutnya.
                    </p>
                </div>

                @if ($activeJuknis)
                    <div class="shrink-0 rounded-xl border border-emerald-200 bg-emerald-50/80 px-4 py-3 sm:max-w-xs">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-emerald-800">
                            Pedoman Aktif
                        </div>
                        <div class="mt-0.5 text-sm font-bold text-emerald-950">
                            Versi {{ $activeJuknis->version_number }}
                        </div>
                        <div class="mt-0.5 text-xs leading-snug text-emerald-900/80">
                            {{ $activeJuknis->title }}
                        </div>
                    </div>
                @endif
            </div>
        </section>

        <section class="sirapi-fade-up rounded-2xl border border-amber-200 bg-amber-50/90 px-5 py-4 shadow-xs sm:flex sm:items-center sm:justify-between sm:gap-4 sm:px-6">
            <div class="space-y-1">
                <h2 class="text-sm font-bold text-amber-950">Sudah pernah mengirim laporan sebelumnya?</h2>
                <p class="text-xs leading-relaxed text-amber-900">
                    Jangan mengirim ulang melalui formulir ini agar tidak terjadi data ganda. Gunakan tautan privat atau token Anda untuk memantau status, mengunduh PDF hasil pemeriksaan, dan mengunggah revisi (V2, V3, dst.).
                </p>
            </div>
            <a
                href="{{ route('submissions.access.create') }}"
                @click.prevent="$dispatch('open-access-modal')"
                aria-haspopup="dialog"
                class="mt-3 inline-flex min-h-[42px] w-full shrink-0 items-center justify-center rounded-xl border border-amber-300 bg-white px-4 py-2 text-xs font-semibold text-amber-950 shadow-xs transition hover:bg-amber-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 sm:mt-0 sm:w-auto sm:text-sm"
            >
                Akses Tautan Privat
            </a>
        </section>

        @if (! $activeJuknis)
            <section class="sirapi-fade-up sirapi-delay-1 rounded-2xl border border-amber-200 bg-amber-50 p-5 shadow-xs sm:p-6">
                <div class="flex items-start gap-3">
                    <svg class="mt-0.5 h-6 w-6 shrink-0 text-amber-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                    </svg>
                    <div class="space-y-1.5">
                        <h2 class="text-base font-semibold text-amber-950">Pengajuan Sementara Belum Dibuka</h2>
                        <p class="text-sm leading-relaxed text-amber-900">
                            Pembimbing PKL belum mengaktifkan versi pedoman (juknis) sebagai acuan pemeriksaan. Silakan coba kembali nanti atau hubungi pembimbing PKL Anda.
                        </p>
                    </div>
                </div>
            </section>
        @else
            <form
                method="POST"
                action="{{ route('submissions.store') }}"
                enctype="multipart/form-data"
                class="sirapi-fade-up sirapi-delay-1 rounded-2xl border border-slate-200/90 bg-white p-5 shadow-xs sm:p-7"
                x-data="{
                    submitting: false,
                    isDragging: false,
                    fileName: '',
                    fileSize: '',
                    fileError: '',
                    formatBytes(bytes) {
                        if (bytes < 1024) return bytes + ' B';
                        if (bytes < 1048576) return (bytes / 1024).toFixed(1).replace('.', ',') + ' KB';
                        return (bytes / 1048576).toFixed(2).replace('.', ',') + ' MB';
                    },
                    handleFile(file) {
                        this.fileError = '';
                        if (!file) {
                            this.fileName = '';
                            this.fileSize = '';
                            return;
                        }
                        const lower = (file.name || '').toLowerCase();
                        if (!lower.endsWith('.docx')) {
                            this.fileName = '';
                            this.fileSize = '';
                            this.fileError = 'Format tidak didukung. Pilih file laporan berekstensi .docx (bukan .doc atau .pdf).';
                            if (this.$refs.documentInput) this.$refs.documentInput.value = '';
                            return;
                        }
                        if (file.size > 20 * 1024 * 1024) {
                            this.fileName = '';
                            this.fileSize = '';
                            this.fileError = 'Ukuran file melebihi batas maksimal 20 MB.';
                            if (this.$refs.documentInput) this.$refs.documentInput.value = '';
                            return;
                        }
                        this.fileName = file.name;
                        this.fileSize = this.formatBytes(file.size);
                    },
                    handleDrop(event) {
                        this.isDragging = false;
                        const files = event.dataTransfer?.files;
                        if (!files || files.length === 0) return;
                        const file = files[0];
                        if (this.$refs.documentInput && typeof DataTransfer !== 'undefined') {
                            const dt = new DataTransfer();
                            dt.items.add(file);
                            this.$refs.documentInput.files = dt.files;
                        }
                        this.handleFile(file);
                    }
                }"
                x-on:submit="if (submitting) { $event.preventDefault(); } else { submitting = true; }"
            >
                @csrf
                <input type="hidden" name="submission_key" value="{{ \Illuminate\Support\Str::uuid()->toString() }}">

                @if ($errors->any())
                    <div role="alert" class="mb-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                        <p class="font-semibold">Mohon periksa kembali isian formulir berikut:</p>
                        <ul class="mt-1.5 list-inside list-disc space-y-0.5 text-rose-800">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="space-y-6">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">1. Identitas Pengajuan</h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Pastikan data sesuai dengan laporan PKL Anda. Tidak perlu mengisi email atau membuat kata sandi.
                        </p>

                        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="student_name" class="block text-sm font-medium text-slate-800">
                                    Nama Lengkap <span class="text-rose-600">*</span>
                                </label>
                                <input
                                    id="student_name"
                                    name="student_name"
                                    type="text"
                                    required
                                    maxlength="150"
                                    autocomplete="name"
                                    value="{{ old('student_name') }}"
                                    placeholder="Contoh: Siti Rahmawati"
                                    class="mt-1.5 block min-h-[44px] w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20 {{ $errors->has('student_name') ? 'border-rose-400' : 'border-slate-300' }}"
                                >
                                @error('student_name')
                                    <p class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="class_name" class="block text-sm font-medium text-slate-800">
                                    Kelas <span class="text-rose-600">*</span>
                                </label>
                                <input
                                    id="class_name"
                                    name="class_name"
                                    type="text"
                                    required
                                    maxlength="50"
                                    value="{{ old('class_name') }}"
                                    placeholder="Contoh: XII TKJ 1"
                                    class="mt-1.5 block min-h-[44px] w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20 {{ $errors->has('class_name') ? 'border-rose-400' : 'border-slate-300' }}"
                                >
                                @error('class_name')
                                    <p class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="nis" class="block text-sm font-medium text-slate-800">
                                    NIS <span class="text-rose-600">*</span>
                                </label>
                                <input
                                    id="nis"
                                    name="nis"
                                    type="text"
                                    required
                                    maxlength="40"
                                    value="{{ old('nis') }}"
                                    placeholder="Contoh: 2324.10.045"
                                    class="mt-1.5 block min-h-[44px] w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20 {{ $errors->has('nis') ? 'border-rose-400' : 'border-slate-300' }}"
                                >
                                @error('nis')
                                    <p class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-2">
                                <label for="internship_place" class="block text-sm font-medium text-slate-800">
                                    Nama Tempat PKL / DUDI <span class="text-rose-600">*</span>
                                </label>
                                <input
                                    id="internship_place"
                                    name="internship_place"
                                    type="text"
                                    required
                                    maxlength="200"
                                    value="{{ old('internship_place') }}"
                                    placeholder="Contoh: PT Maju Teknologi Nusantara"
                                    class="mt-1.5 block min-h-[44px] w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20 {{ $errors->has('internship_place') ? 'border-rose-400' : 'border-slate-300' }}"
                                >
                                @error('internship_place')
                                    <p class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-2">
                                <label for="whatsapp" class="block text-sm font-medium text-slate-800">
                                    Nomor WhatsApp <span class="text-rose-600">*</span>
                                </label>
                                <input
                                    id="whatsapp"
                                    name="whatsapp"
                                    type="tel"
                                    inputmode="tel"
                                    required
                                    maxlength="30"
                                    autocomplete="tel"
                                    value="{{ old('whatsapp') }}"
                                    placeholder="Contoh: 081234567890"
                                    class="mt-1.5 block min-h-[44px] w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20 {{ $errors->has('whatsapp') ? 'border-rose-400' : 'border-slate-300' }}"
                                >
                                <p class="mt-1 text-xs text-slate-500">
                                    Hanya digunakan pembimbing jika perlu menghubungi Anda secara manual (tidak ada pesan otomatis).
                                </p>
                                @error('whatsapp')
                                    <p class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-slate-200 pt-6">
                        <h2 class="text-base font-semibold text-slate-900">2. Unggah File Laporan (.docx)</h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Hanya menerima format Microsoft Word modern <strong>.docx</strong> tanpa kata sandi dan tanpa makro, maksimal <strong>20 MB</strong>. Format .doc lama dan .pdf tidak didukung.
                        </p>

                        <div
                            class="mt-4 rounded-2xl border-2 border-dashed p-5 text-center transition sm:p-6"
                            :class="isDragging
                                ? 'border-teal-500 bg-teal-50/70'
                                : (fileError ? 'border-rose-300 bg-rose-50/40' : 'border-slate-300 bg-slate-50/60 hover:border-teal-400 hover:bg-teal-50/30')"
                            x-on:dragover.prevent="isDragging = true"
                            x-on:dragleave.prevent="isDragging = false"
                            x-on:drop.prevent="handleDrop($event)"
                        >
                            <input
                                id="document"
                                name="document"
                                type="file"
                                required
                                x-ref="documentInput"
                                accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                class="sr-only"
                                x-on:change="handleFile($event.target.files[0] ?? null)"
                            >

                            <svg class="mx-auto h-10 w-10 text-teal-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m6.75 12-3-3m0 0-3 3m3-3v6m-1.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                            </svg>

                            <p class="mt-2.5 text-sm font-medium text-slate-800">
                                Seret file .docx ke sini, atau
                                <label
                                    for="document"
                                    class="cursor-pointer font-semibold text-teal-700 underline decoration-teal-400 underline-offset-4 hover:text-teal-900"
                                >
                                    pilih dari perangkat Anda
                                </label>
                            </p>
                            <p class="mt-1 text-xs text-slate-500">
                                Maksimal 1 file .docx &bull; 20 MB &bull; Versi pedoman terkunci pada v{{ $activeJuknis->version_number }}
                            </p>

                            <div
                                x-show="fileName"
                                x-cloak
                                class="mt-4 inline-flex max-w-full items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-left text-xs font-medium text-emerald-950"
                            >
                                <svg class="h-4 w-4 shrink-0 text-emerald-700" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                </svg>
                                <span class="truncate" x-text="fileName"></span>
                                <span class="shrink-0 text-emerald-800" x-text="'(' + fileSize + ')'"></span>
                            </div>

                            <p x-show="fileError" x-cloak class="mt-3 text-xs font-medium text-rose-700" x-text="fileError"></p>
                        </div>

                        @error('document')
                            <p class="mt-1.5 text-xs font-medium text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <label class="flex cursor-pointer items-start gap-3">
                            <input
                                id="privacy_consent"
                                name="privacy_consent"
                                type="checkbox"
                                value="1"
                                required
                                @checked(old('privacy_consent'))
                                class="mt-0.5 h-5 w-5 shrink-0 rounded border-slate-300 text-teal-700 focus:ring-teal-600"
                            >
                            <span class="text-xs leading-relaxed text-slate-700 sm:text-sm">
                                Saya menyetujui penyimpanan identitas di atas dan dokumen laporan di penyimpanan privat sekolah untuk keperluan pemeriksaan serta bimbingan revisi PKL. Dokumen tidak dikirim ke layanan AI eksternal dan hanya dapat diakses oleh pembimbing serta pemegang tautan privat saya.
                            </span>
                        </label>
                        @error('privacy_consent')
                            <p class="mt-2 text-xs font-medium text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-xs text-slate-500">
                            Pastikan file sudah versi terbaik sebelum dikirim. File asli Anda tidak akan diubah oleh sistem.
                        </p>
                        <button
                            type="submit"
                            :disabled="submitting"
                            class="sirapi-btn-shimmer inline-flex min-h-[48px] w-full shrink-0 items-center justify-center gap-2 rounded-xl bg-teal-700 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70 sm:w-auto"
                        >
                            <svg x-show="submitting" x-cloak class="h-4 w-4 animate-spin text-white" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4Z"></path>
                            </svg>
                            <span x-text="submitting ? 'Mengunggah & Memeriksa...' : 'Kirim Laporan PKL'">Kirim Laporan PKL</span>
                        </button>
                    </div>
                </div>
            </form>
        @endif
    </div>
</x-layouts.public>