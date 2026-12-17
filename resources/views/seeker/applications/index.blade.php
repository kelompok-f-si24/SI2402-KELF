<x-layouts.dashboard title="Riwayat Lamaran">
    <x-page-header title="Riwayat Lamaran" subtitle="Daftar semua lowongan yang pernah Anda lamar.">
        @if (Route::has('seeker.applications.status'))
            <a href="{{ route('seeker.applications.status') }}" class="btn btn-secondary"><x-icon name="check-circle" class="size-4" /> Lihat Status</a>
        @endif
    </x-page-header>

    <div class="card overflow-hidden">
        @if ($applications->isEmpty())
            <x-empty-state icon="clipboard" title="Belum ada riwayat lamaran" message="Lamaran yang Anda kirim akan tercatat di sini.">
                <a href="{{ route('seeker.jobs.index') }}" class="btn btn-primary">Cari Lowongan</a>
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">Posisi</th>
                            <th class="table-th">Perusahaan</th>
                            <th class="table-th">Tanggal Melamar</th>
                            <th class="table-th">Status</th>
                            <th class="table-th text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($applications as $application)
                            <tr class="hover:bg-slate-50/60">
                                <td class="table-td">
                                    <p class="font-medium text-slate-900">{{ $application->jobListing->title }}</p>
                                    <p class="text-xs text-slate-500">{{ $application->jobListing->location }}</p>
                                </td>
                                <td class="table-td">{{ $application->jobListing->company->name }}</td>
                                <td class="table-td whitespace-nowrap">{{ $application->created_at->translatedFormat('d M Y') }}</td>
                                <td class="table-td"><x-badge :color="$application->status->color()">{{ $application->status->label() }}</x-badge></td>
                                <td class="table-td text-right">
                                    <a href="{{ route('seeker.applications.show', $application) }}" class="btn btn-secondary btn-sm"><x-icon name="eye" class="size-4" /> Detail</a>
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
