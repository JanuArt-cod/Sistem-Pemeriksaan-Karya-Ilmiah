<x-layouts.admin
    title="Edit Versi Draft {{ $version->version_number }}"
    subtitle="Perbarui metadata atau ganti dokumen sumber selama versi masih berstatus draft"
>
    <div class="mb-5">
        <a
            href="{{ route('admin.juknis.show', $version) }}"
            class="inline-flex items-center text-sm font-medium text-teal-700 hover:text-teal-800"
        >
            &larr; Kembali ke detail versi {{ $version->version_number }}
        </a>
    </div>

    <div class="max-w-3xl rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold text-slate-900">Edit Versi Draft</h2>
            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $version->status->badgeClass() }}">
                {{ $version->status->label() }}
            </span>
        </div>

        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                Mohon periksa kembali isian yang ditandai merah. Jika Anda hendak mengganti file dokumen, silakan pilih ulang berkasnya.
            </div>
        @endif

        <form
            method="POST"
            action="{{ route('admin.juknis.update', $version) }}"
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
            @method('PUT')

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                <div class="sm:col-span-1">
                    <label for="version_number" class="block text-sm font-medium text-slate-800">
                        Nomor Versi <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="version_number"
                        name="version_number"
                        type="text"
                        value="{{ old('version_number', $version->version_number) }}"
                        maxlength="30"
                        required
                        @error('version_number') aria-invalid="true" aria-describedby="version_number-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('version_number') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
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
                        value="{{ old('title', $version->title) }}"
                        maxlength="200"
                        required
                        @error('title') aria-invalid="true" aria-describedby="title-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('title') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                    >
                    @error('title')
                        <p id="title-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Dokumen Saat Ini</p>
                <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-slate-900">{{ $version->source_filename }}</p>
                        <p class="text-xs text-slate-600">
                            {{ $version->formattedFileSize() }} &middot; SHA-256: <code class="font-mono">{{ substr($version->sha256, 0, 12) }}...</code>
                        </p>
                    </div>
                    <a
                        href="{{ route('admin.juknis.document', $version) }}"
                        class="inline-flex shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100"
                    >
                        Unduh File
                    </a>
                </div>
            </div>

            <div>
                <label for="document" class="block text-sm font-medium text-slate-800">
                    Ganti Dokumen Pedoman (Opsional)
                </label>
                <input
                    id="document"
                    name="document"
                    type="file"
                    accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                    @change="onFileChange($event)"
                    @error('document') aria-invalid="true" aria-describedby="document-error" @enderror
                    class="mt-1.5 block w-full rounded-lg border bg-slate-50 px-3 py-2 text-sm text-slate-700 file:mr-4 file:rounded-md file:border-0 file:bg-teal-700 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-teal-800 focus:outline-none focus:ring-2 {{ $errors->has('document') ? 'border-rose-500 focus:ring-rose-200' : 'border-slate-300 focus:ring-teal-200' }}"
                >
                <p class="mt-1.5 text-xs text-slate-500">
                    Biarkan kosong jika tidak ingin mengganti dokumen saat ini. Format: PDF atau DOCX, maksimal 20 MB.
                </p>
                <div x-show="fileName" x-cloak class="mt-2 rounded-lg border px-3 py-2 text-xs" :class="fileTooLarge ? 'border-rose-300 bg-rose-50 text-rose-800' : 'border-slate-200 bg-slate-50 text-slate-700'">
                    Pengganti dipilih: <span class="font-medium" x-text="fileName"></span> (<span x-text="fileSizeLabel"></span>)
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
                    @error('notes') aria-invalid="true" aria-describedby="notes-error" @enderror
                    class="mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 focus:outline-none focus:ring-2 {{ $errors->has('notes') ? 'border-rose-500 focus:border-rose-600 focus:ring-rose-200' : 'border-slate-300 focus:border-teal-700 focus:ring-teal-200' }}"
                >{{ old('notes', $version->notes) }}</textarea>
                @error('notes')
                    <p id="notes-error" role="alert" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col-reverse gap-2 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
                <a
                    href="{{ route('admin.juknis.show', $version) }}"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    Batal
                </a>
                <button
                    type="submit"
                    :disabled="isSubmitting"
                    class="inline-flex items-center justify-center rounded-lg bg-teal-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 disabled:cursor-not-allowed disabled:opacity-70"
                >
                    <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan Perubahan'">Simpan Perubahan</span>
                </button>
            </div>
        </form>
    </div>
</x-layouts.admin>