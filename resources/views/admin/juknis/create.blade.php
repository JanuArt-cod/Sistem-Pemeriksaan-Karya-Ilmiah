<x-layouts.admin
    title="Tambah Versi Juknis Draft"
    subtitle="Unggah dokumen pedoman sumber sebelum menambahkan aturan pemeriksaan"
>
    <div class="mb-5">
        <a
            href="{{ route('admin.juknis.index') }}"
            class="inline-flex items-center text-sm font-medium text-teal-700 hover:text-teal-800"
        >
            &larr; Kembali ke daftar juknis
        </a>
    </div>

    <div class="max-w-3xl rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
        <h2 class="text-base font-semibold text-slate-900">Informasi Versi &amp; Dokumen Sumber</h2>
        <p class="mt-1 text-sm text-slate-600">
            Versi baru akan disimpan sebagai <strong>Draft</strong> sehingga Anda masih dapat mengubah metadata, mengganti dokumen, dan menyusun aturan pemeriksaan sebelum mengaktifkannya.
        </p>

        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                Mohon periksa kembali isian yang ditandai merah. Jika sebelumnya sudah memilih file dokumen, silakan pilih ulang sebelum mengirim.
            </div>
        @endif

        <form
            method="POST"
            action="{{ route('admin.juknis.store') }}"
            enctype="multipart/form-data"
            class="mt-6 space-y-5"
            x-data="{
                fileName: '',
                fileSizeLabel: '',
                fileTooLarge: false,
                isSubmitting: false,
                onFileChange(event) {
                    const file = event.target.files?.[0];
                    if (!file) {
                        this.fileName = '';
                        this.fileSizeLabel = '';
                        this.fileTooLarge = false;
                        return;
                    }
                    this.fileName = file.name;
                    this.fileTooLarge = file.size > 20 * 1024 * 1024;
                    if (file.size < 1024) {
                        this.fileSizeLabel = file.size + ' B';
                    } else if (file.size < 1048576) {
                        this.fileSizeLabel = (file.size / 1024).toFixed(1) + ' KB';
                    } else {
                        this.fileSizeLabel = (file.size / 1048576).toFixed(2) + ' MB';
                    }
                }
            }"
            @pageshow.window="isSubmitting = false"
            @submit="if (isSubmitting) { $event.preventDefault(); return; } if ($el.checkValidity()) { isSubmitting = true; }"
        >
            @csrf

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                <div class="sm:col-span-1">
                    <label for="version_number" class="block text-sm font-medium text-slate-800">
                        Nomor Versi <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="version_number"
                        name="version_number"
                        type="text"
                        value="{{ old('version_number') }}"
                        maxlength="30"
                        required
                        placeholder="2026.1"
                        @error('version_number') aria-invalid="true" aria-describedby="version_number-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('version_number') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                    <p class="mt-1 text-xs text-slate-500">Huruf, angka, titik, -, atau _.</p>
                    @error('version_number')
                        <p id="version_number-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="title" class="block text-sm font-medium text-slate-800">
                        Judul Pedoman <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="title"
                        name="title"
                        type="text"
                        value="{{ old('title') }}"
                        maxlength="200"
                        required
                        placeholder="Pedoman Laporan PKL SMK Bina Insan Mandiri"
                        @error('title') aria-invalid="true" aria-describedby="title-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('title') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                    @error('title')
                        <p id="title-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="document" class="block text-sm font-medium text-slate-800">
                    Dokumen Pedoman Sumber (PDF / DOCX) <span class="text-rose-600">*</span>
                </label>
                <input
                    id="document"
                    name="document"
                    type="file"
                    accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                    required
                    @change="onFileChange($event)"
                    @error('document') aria-invalid="true" aria-describedby="document-error" @enderror
                    class="mt-1.5 block w-full rounded-lg border bg-slate-50 px-3 py-2 text-sm text-slate-700 file:mr-4 file:rounded-md file:border-0 file:bg-teal-700 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-teal-800 focus:outline-none focus:ring-2 {{ $errors->has('document') ? 'border-rose-500 focus:ring-rose-200' : 'border-slate-300 focus:ring-teal-200' }}"
                >
                <p class="mt-1.5 text-xs text-slate-500">
                    Format yang diterima: <strong>PDF</strong> atau <strong>DOCX</strong> (tanpa macro/objek tertanam), maksimal <strong>20 MB</strong>. File disimpan di penyimpanan privat di luar folder publik.
                </p>
                <div x-show="fileName" x-cloak class="mt-2 rounded-lg border px-3 py-2 text-xs" :class="fileTooLarge ? 'border-rose-300 bg-rose-50 text-rose-800' : 'border-slate-200 bg-slate-50 text-slate-700'">
                    File dipilih: <span class="font-medium" x-text="fileName"></span> (<span x-text="fileSizeLabel"></span>)
                    <span x-show="fileTooLarge" class="ml-1 font-semibold">&mdash; melebihi batas 20 MB.</span>
                </div>
                @error('document')
                    <p id="document-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="notes" class="block text-sm font-medium text-slate-800">
                    Catatan Versi (Opsional)
                </label>
                <textarea
                    id="notes"
                    name="notes"
                    rows="4"
                    maxlength="5000"
                    placeholder="Misalnya: mengacu pada buku pedoman tahun 2023, struktur BAB II menggabungkan Visi dan Misi."
                    @error('notes') aria-invalid="true" aria-describedby="notes-error" @enderror
                    class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('notes') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                >{{ old('notes') }}</textarea>
                @error('notes')
                    <p id="notes-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col-reverse gap-2 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
                <a
                    href="{{ route('admin.juknis.index') }}"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    Batal
                </a>
                <button
                    type="submit"
                    :disabled="isSubmitting"
                    class="inline-flex items-center justify-center rounded-lg bg-teal-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 disabled:cursor-not-allowed disabled:opacity-70"
                >
                    <span x-text="isSubmitting ? 'Mengunggah...' : 'Simpan Draft'">Simpan Draft</span>
                </button>
            </div>
        </form>
    </div>
</x-layouts.admin>