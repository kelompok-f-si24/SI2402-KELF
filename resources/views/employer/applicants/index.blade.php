<x-layouts.dashboard title="Daftar Pelamar">
    <x-page-header title="Daftar Pelamar" subtitle="Tinjau kandidat dan perbarui status lamaran mereka." />

    <form method="GET" class="card mb-6 grid gap-3 p-4 md:grid-cols-[1fr_14rem_12rem_auto]">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama atau email kandidat" maxlength="100" class="form-input">
        <select name="job" class="form-input" aria-label="Lowongan">
            <option value="">Semua lowongan</option>
            @foreach ($jobOptions as $id => $title)
                <option value="{{ $id }}" @selected((int) request('job') === $id)>{{ $title }}</option>
            @endforeach
        </select>
        <select name="status" class="form-input" aria-label="Status">
            <option value="">Semua status</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-primary"><x-icon name="filter" class="size-4" /> Filter</button>
    </form>

    <div class="card overflow-hidden">
        @if ($applications->isEmpty())
            <x-empty-state icon="users" title="Belum ada pelamar" message="Kandidat yang melamar lowongan Anda akan tampil di sini." />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">Kandidat</th>
                            <th class="table-th">Lowongan</th>
                            <th class="table-th">Tanggal</th>
                            <th class="table-th">Status</th>
                            <th class="table-th">Ubah Status</th>
                            <th class="table-th text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($applications as $application)
                            <tr class="hover:bg-slate-50/60">
                                <td class="table-td">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :src="$application->user->avatarUrl()" :initials="$application->user->initials()" size="size-9" />
                                        <div>
                                            <p class="font-medium text-slate-900">{{ $application->user->name }}</p>
                                            <p class="text-xs text-slate-500">{{ $application->user->email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="table-td">{{ $application->jobListing->title }}</td>
                                <td class="table-td whitespace-nowrap">{{ $application->created_at->translatedFormat('d M Y') }}</td>
                                <td class="table-td"><x-badge :color="$application->status->color()">{{ $application->status->label() }}</x-badge></td>
                                <td class="table-td">
                                    <form method="POST" action="{{ route('employer.applicants.status', $application) }}" class="flex gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <select name="status" class="form-input py-1.5 text-xs" aria-label="Status baru">
                                            @foreach ($statuses as $value => $label)
                                                <option value="{{ $value }}" @selected($application->status->value === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                                    </form>
                                </td>
                                <td class="table-td text-right">
                                    <a href="{{ route('employer.applicants.show', $application) }}" class="btn btn-secondary btn-sm"><x-icon name="eye" class="size-4" /> Profil</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-4 py-3">{{ $applications->links() }}</div>
        @endif
    </div>
</x-layouts.dashboard>
