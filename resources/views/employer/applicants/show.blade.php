<x-layouts.dashboard title="Detail Kandidat">
    <x-page-header title="Detail Kandidat" :subtitle="'Melamar untuk '.$application->jobListing->title" :back="route('employer.applicants.index')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card p-6">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                    <x-avatar :src="$candidate->avatarUrl()" :initials="$candidate->initials()" size="size-20" class="text-xl" />
                    <div class="flex-1">
                        <h2 class="text-xl font-bold text-slate-900">{{ $candidate->name }}</h2>
                        <div class="mt-2 grid gap-1.5 text-sm text-slate-600 sm:grid-cols-2">
                            <p class="flex items-center gap-2"><x-icon name="mail" class="size-4 text-slate-400" /> {{ $candidate->email }}</p>
                            <p class="flex items-center gap-2"><x-icon name="phone" class="size-4 text-slate-400" /> {{ $candidate->phone ?? '-' }}</p>
                            <p class="flex items-center gap-2"><x-icon name="map-pin" class="size-4 text-slate-400" /> {{ $candidate->profile?->domicile ?? '-' }}</p>
                            @if ($candidate->profile?->portfolio_url)
                                <p class="flex items-center gap-2"><x-icon name="link" class="size-4 text-slate-400" />
                                    <a href="{{ $candidate->profile->portfolio_url }}" target="_blank" rel="noopener noreferrer" class="truncate text-navy-700 hover:underline">Portofolio</a>
                                </p>
                            @endif
                        </div>
                    </div>
                </div>
                @if ($candidate->profile?->summary)
                    <div class="mt-6 border-t border-slate-100 pt-5">
                        <h3 class="mb-2 text-sm font-semibold text-slate-900">Ringkasan Diri</h3>
                        <p class="text-sm whitespace-pre-line text-slate-600">{{ $candidate->profile->summary }}</p>
                    </div>
                @endif
            </div>

            <div class="card p-6">
                <h3 class="mb-4 flex items-center gap-2 font-semibold text-slate-900"><x-icon name="academic" class="size-5" /> Pendidikan</h3>
                @forelse ($candidate->educations as $education)
                    <div class="border-l-2 border-sky-200 py-1 pl-4 not-last:mb-4">
                        <p class="font-medium text-slate-900">{{ $education->institution }}</p>
                        <p class="text-sm text-slate-600">{{ $education->level->label() }}{{ $education->major ? ' - '.$education->major : '' }}</p>
                        <p class="text-xs text-slate-500">{{ $education->period() }}</p>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Kandidat belum menambahkan riwayat pendidikan.</p>
                @endforelse
            </div>

            <div class="card p-6">
                <h3 class="mb-4 flex items-center gap-2 font-semibold text-slate-900"><x-icon name="briefcase" class="size-5" /> Pengalaman Kerja</h3>
                @forelse ($candidate->workExperiences as $experience)
                    <div class="border-l-2 border-navy-200 py-1 pl-4 not-last:mb-4">
                        <p class="font-medium text-slate-900">{{ $experience->position }} &middot; {{ $experience->company_name }}</p>
                        <p class="text-xs text-slate-500">{{ $experience->employment_type->label() }} &middot; {{ $experience->period() }}</p>
                        @if ($experience->description)
                            <p class="mt-1 text-sm whitespace-pre-line text-slate-600">{{ $experience->description }}</p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Kandidat belum menambahkan pengalaman kerja.</p>
                @endforelse
            </div>

            <div class="card p-6">
                <h3 class="mb-4 flex items-center gap-2 font-semibold text-slate-900"><x-icon name="sparkles" class="size-5" /> Skill</h3>
                @if ($candidate->skills->isEmpty())
                    <p class="text-sm text-slate-500">Kandidat belum menambahkan skill.</p>
                @else
                    <div class="flex flex-wrap gap-2">
                        @foreach ($candidate->skills as $skill)
                            <x-badge :color="$skill->type->color()">{{ $skill->name }} &middot; {{ $skill->level->label() }}</x-badge>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="card p-6">
                <h3 class="mb-3 font-semibold text-slate-900">Surat Lamaran</h3>
                <p class="text-sm whitespace-pre-line text-slate-600">{{ $application->cover_letter ?: 'Kandidat tidak menyertakan surat lamaran.' }}</p>
            </div>
        </div>

        <div class="space-y-6 lg:self-start">
            <div class="card p-6">
                <h3 class="mb-1 font-semibold text-slate-900">Status Lamaran</h3>
                <p class="mb-4 text-xs text-slate-500">Melamar {{ $application->created_at->translatedFormat('d M Y, H:i') }}</p>
                <x-badge :color="$application->status->color()" class="mb-4 text-sm">{{ $application->status->label() }}</x-badge>

                <form method="POST" action="{{ route('employer.applicants.status', $application) }}" class="space-y-3">
                    @csrf
                    @method('PATCH')
                    <x-form.select name="status" label="Ubah status menjadi" :options="$statuses" :value="$application->status" :placeholder="false" required />
                    <button type="submit" class="btn btn-primary w-full">Perbarui Status</button>
                </form>
            </div>

            <div class="card p-6">
                <h3 class="mb-4 font-semibold text-slate-900">CV Kandidat</h3>
                @if ($application->cv_path)
                    <div class="flex items-center gap-3 rounded-xl border border-slate-200 p-3">
                        <div class="flex size-10 items-center justify-center rounded-lg bg-red-50 text-red-600"><x-icon name="document" class="size-5" /></div>
                        <p class="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">{{ $application->cv_original_name }}</p>
                    </div>
                    <a href="{{ route('employer.applicants.cv', $application) }}" class="btn btn-secondary mt-4 w-full"><x-icon name="download" class="size-4" /> Unduh CV</a>
                @else
                    <p class="text-sm text-slate-500">Tidak ada CV yang dilampirkan.</p>
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
