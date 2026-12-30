<x-layouts.dashboard title="Detail Pengguna">
    <x-page-header title="Detail Pengguna" :back="route('admin.users.index')">
        @unless ($user->is(auth()->user()))
            <button type="button" data-modal-open="toggle-user-modal" class="btn {{ $user->is_active ? 'btn-danger' : 'btn-success' }}">
                <x-icon :name="$user->is_active ? 'lock' : 'unlock'" class="size-4" /> {{ $user->is_active ? 'Nonaktifkan Akun' : 'Aktifkan Akun' }}
            </button>
        @endunless
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card p-6 text-center lg:self-start">
            <x-avatar :src="$user->avatarUrl()" :initials="$user->initials()" size="size-24" class="mx-auto text-2xl" />
            <h2 class="mt-4 text-lg font-bold text-slate-900">{{ $user->name }}</h2>
            <p class="text-sm text-slate-500">{{ $user->email }}</p>
            <div class="mt-3 flex justify-center gap-2">
                <x-badge :color="$user->role->color()">{{ $user->role->label() }}</x-badge>
                <x-badge :color="$user->is_active ? 'green' : 'red'">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge>
            </div>
            <dl class="mt-6 space-y-3 border-t border-slate-100 pt-5 text-left text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">Telepon</dt><dd class="font-medium">{{ $user->phone ?? '-' }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Terdaftar</dt><dd class="font-medium">{{ $user->created_at->translatedFormat('d M Y') }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Terakhir diperbarui</dt><dd class="font-medium">{{ $user->updated_at->diffForHumans() }}</dd></div>
            </dl>
        </div>

        <div class="space-y-6 lg:col-span-2">
            @if ($user->isJobSeeker())
                <div class="grid gap-4 sm:grid-cols-4">
                    <x-stat-card label="Lamaran" :value="$user->applications_count" icon="clipboard" />
                    <x-stat-card label="Pendidikan" :value="$user->educations_count" icon="academic" tone="sky" />
                    <x-stat-card label="Skill" :value="$user->skills_count" icon="sparkles" tone="sky" />
                    <x-stat-card label="Pengalaman" :value="$user->work_experiences_count" icon="briefcase" tone="sky" />
                </div>
                <div class="card p-6">
                    <h3 class="mb-3 font-semibold text-slate-900">Profil Pencari Kerja</h3>
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-slate-500">Domisili</dt><dd class="font-medium">{{ $user->profile?->domicile ?? '-' }}</dd></div>
                        <div><dt class="text-slate-500">CV</dt><dd class="font-medium">{{ $user->cv?->original_name ?? 'Belum diunggah' }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-slate-500">Ringkasan</dt><dd class="whitespace-pre-line">{{ $user->profile?->summary ?? '-' }}</dd></div>
                    </dl>
                </div>
                <div class="card p-6">
                    <h3 class="mb-3 font-semibold text-slate-900">Lamaran Terbaru</h3>
                    @forelse ($recentApplications as $application)
                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 py-2.5 text-sm last:border-0">
                            <span><span class="font-medium text-slate-900">{{ $application->jobListing->title }}</span> <span class="text-slate-500">&middot; {{ $application->jobListing->company->name }}</span></span>
                            <x-badge :color="$application->status->color()">{{ $application->status->label() }}</x-badge>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Belum pernah melamar.</p>
                    @endforelse
                </div>
            @elseif ($user->isEmployer())
                <div class="card p-6">
                    <h3 class="mb-3 font-semibold text-slate-900">Perusahaan</h3>
                    @if ($user->company)
                        <div class="flex items-center gap-4">
                            <x-avatar :src="$user->company->logoUrl()" :initials="$user->company->initials()" size="size-14" rounded="rounded-xl" />
                            <div class="flex-1">
                                <p class="font-semibold text-slate-900">{{ $user->company->name }}</p>
                                <p class="text-sm text-slate-500">{{ $user->company->industry }} &middot; {{ $companyJobsCount }} lowongan</p>
                            </div>
                            <a href="{{ route('admin.companies.show', $user->company) }}" class="btn btn-secondary btn-sm">Kelola</a>
                        </div>
                    @else
                        <p class="text-sm text-slate-500">Employer ini belum membuat profil perusahaan.</p>
                    @endif
                </div>
            @else
                <div class="card p-6 text-sm text-slate-600">Akun administrator platform Lokerin.</div>
            @endif
        </div>
    </div>

    @unless ($user->is(auth()->user()))
        <x-confirm-modal id="toggle-user-modal" :action="route('admin.users.toggle', $user)" method="PATCH"
            :variant="$user->is_active ? 'danger' : 'primary'"
            :title="$user->is_active ? 'Nonaktifkan akun?' : 'Aktifkan akun?'"
            :message="$user->is_active ? $user->name.' tidak akan bisa login sampai akunnya diaktifkan kembali.' : $user->name.' akan dapat login kembali.'"
            :confirm-label="$user->is_active ? 'Ya, nonaktifkan' : 'Ya, aktifkan'" />
    @endunless
</x-layouts.dashboard>
