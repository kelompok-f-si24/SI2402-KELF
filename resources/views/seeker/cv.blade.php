<x-layouts.dashboard title="Upload CV">
    <x-page-header title="Curriculum Vitae (CV)" subtitle="CV ini akan dikirim otomatis setiap kali Anda melamar pekerjaan." />

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="card p-6">
            <h2 class="mb-4 font-semibold text-slate-900">CV Saat Ini</h2>
            @if ($cv)
                <div class="flex items-center gap-4 rounded-xl border border-slate-200 p-4">
                    <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-600"><x-icon name="document" class="size-6" /></div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium text-slate-900">{{ $cv->original_name }}</p>
                        <p class="text-xs text-slate-500">{{ $cv->readableSize() }} &middot; Diunggah {{ $cv->updated_at->translatedFormat('d M Y, H:i') }}</p>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ route('seeker.cv.download') }}" class="btn btn-secondary"><x-icon name="download" class="size-4" /> Unduh</a>
                    <button type="button" data-modal-open="delete-cv-modal" class="btn bg-red-50 text-red-700 hover:bg-red-100"><x-icon name="trash" class="size-4" /> Hapus CV</button>
                </div>
                <x-confirm-modal id="delete-cv-modal" :action="route('seeker.cv.destroy')" method="DELETE" title="Hapus CV?"
                    message="CV akan dihapus. Lamaran yang sudah terkirim tetap menyimpan salinan CV-nya." confirm-label="Ya, hapus CV" />
            @else
                <x-empty-state icon="document" title="Belum ada CV" message="Unggah CV agar Anda dapat melamar pekerjaan." />
            @endif
        </div>

        <form method="POST" action="{{ route('seeker.cv.store') }}" enctype="multipart/form-data" class="card p-6">
            @csrf
            <h2 class="mb-4 font-semibold text-slate-900">{{ $cv ? 'Ganti CV' : 'Unggah CV' }}</h2>

            <label for="cv" class="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-300 bg-slate-50 px-6 py-10 text-center transition hover:border-navy-400 hover:bg-navy-50/40 @error('cv') border-red-300 @enderror">
                <x-icon name="upload" class="size-10 text-navy-600" />
                <p class="mt-3 text-sm font-semibold text-slate-900">Klik untuk memilih file</p>
                <p id="cv-file-name" class="mt-1 text-xs text-slate-500">PDF, DOC, atau DOCX. Maksimal 2 MB.</p>
                <input id="cv" type="file" name="cv" accept=".pdf,.doc,.docx" required class="sr-only" data-file-input="cv-file-name">
            </label>
            @error('cv')
                <p class="form-error">{{ $message }}</p>
            @enderror

            <button type="submit" class="btn btn-primary mt-5 w-full">{{ $cv ? 'Ganti CV' : 'Unggah CV' }}</button>
        </form>
    </div>
</x-layouts.dashboard>
