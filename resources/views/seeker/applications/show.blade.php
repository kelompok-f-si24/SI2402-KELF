<x-layouts.dashboard title="Detail Lamaran">
    <x-page-header title="Detail Lamaran" :back="route('seeker.applications.index')" />

    @php
        $job = $application->jobListing;
        $isRejected = $application->status === \App\Enums\ApplicationStatus::Rejected;
        $steps = [\App\Enums\ApplicationStatus::Pending, \App\Enums\ApplicationStatus::Processing, $isRejected ? \App\Enums\ApplicationStatus::Rejected : \App\Enums\ApplicationStatus::Passed];
        $currentIndex = array_search($application->status, $steps, true);
    @endphp

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card p-6">
                <div class="flex items-start gap-4">
                    <x-avatar :src="$job->company->logoUrl()" :initials="$job->company->initials()" size="size-14" rounded="rounded-xl" />
                    <div class="flex-1">
                        <h2 class="text-xl font-bold text-slate-900">{{ $job->title }}</h2>
                        <p class="text-slate-600">{{ $job->company->name }} &middot; {{ $job->location }}</p>
                        <p class="mt-1 text-sm text-slate-500">Dilamar pada {{ $application->created_at->translatedFormat('d F Y, H:i') }}</p>
                    </div>
                    <x-badge :color="$application->status->color()" class="text-sm">{{ $application->status->label() }}</x-badge>
                </div>
            </div>

            <div class="card p-6">
                <h3 class="mb-6 font-semibold text-slate-900">Progres Seleksi</h3>
                <ol class="grid gap-6 sm:grid-cols-3">
                    @foreach ($steps as $index => $step)
                        @php($reached = $index <= $currentIndex)
                        <li class="flex items-center gap-3 sm:flex-col sm:text-center">
                            <span @class([
                                'flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                'bg-red-600 text-white' => $reached && $step === \App\Enums\ApplicationStatus::Rejected,
                                'bg-navy-800 text-white' => $reached && $step !== \App\Enums\ApplicationStatus::Rejected,
                                'bg-slate-100 text-slate-400' => ! $reached,
                            ])>
                                @if ($reached)
                                    <x-icon :name="$step === \App\Enums\ApplicationStatus::Rejected ? 'x' : 'check'" class="size-5" />
                                @else
                                    {{ $index + 1 }}
                                @endif
                            </span>
                            <span class="text-sm font-medium {{ $reached ? 'text-slate-900' : 'text-slate-400' }}">{{ $step->label() }}</span>
                        </li>
                    @endforeach
                </ol>
                <div class="mt-6 rounded-xl bg-sky-50 p-4 text-sm text-navy-900">{{ $application->status->description() }}</div>
                @if ($application->status_updated_at)
                    <p class="mt-3 text-xs text-slate-500">Terakhir diperbarui {{ $application->status_updated_at->translatedFormat('d F Y, H:i') }}</p>
                @endif
            </div>

            <div class="card p-6">
                <h3 class="mb-3 font-semibold text-slate-900">Surat Lamaran</h3>
                <p class="text-sm whitespace-pre-line text-slate-600">{{ $application->cover_letter ?: 'Tidak ada surat lamaran.' }}</p>
                @if ($application->cv_original_name)
                    <p class="mt-4 flex items-center gap-2 text-sm text-slate-600"><x-icon name="document" class="size-5 text-red-500" /> CV terkirim: {{ $application->cv_original_name }}</p>
                @endif
            </div>
        </div>

        <div class="card p-6 lg:self-start">
            <h3 class="mb-4 font-semibold text-slate-900">Ringkasan Lowongan</h3>
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Jenis</dt><dd class="font-medium">{{ $job->employment_type->label() }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Sistem Kerja</dt><dd class="font-medium">{{ $job->work_system->label() }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Gaji</dt><dd class="text-right font-medium">{{ $job->salaryRange() }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Status Lowongan</dt><dd><x-badge :color="$job->isOpen() ? 'green' : 'gray'">{{ $job->isOpen() ? 'Aktif' : 'Ditutup' }}</x-badge></dd></div>
            </dl>
            <a href="{{ route('seeker.jobs.show', $job) }}" class="btn btn-secondary mt-5 w-full">Lihat Lowongan</a>
        </div>
    </div>
</x-layouts.dashboard>
