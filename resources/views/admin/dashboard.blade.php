<x-layouts.dashboard title="Dashboard Admin">
    <x-page-header title="Monitoring Sistem" subtitle="Ringkasan data utama dan aktivitas platform Lokerin." />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Total Pengguna" :value="$stats['users']" icon="users" :href="route('admin.users.index')" />
        <x-stat-card label="Pencari Kerja" :value="$stats['seekers']" icon="user" tone="sky" :href="route('admin.users.index', ['role' => 'job_seeker'])" />
        <x-stat-card label="Employer" :value="$stats['employers']" icon="briefcase" tone="sky" :href="route('admin.users.index', ['role' => 'employer'])" />
        <x-stat-card label="Perusahaan" :value="$stats['companies']" icon="building" :href="route('admin.companies.index')" />
        <x-stat-card label="Lowongan Aktif" :value="$stats['activeJobs']" icon="check-circle" tone="green" :href="route('admin.jobs.index', ['status' => 'active'])" />
        <x-stat-card label="Lowongan Ditutup" :value="$stats['closedJobs']" icon="lock" tone="gray" :href="route('admin.jobs.index', ['status' => 'closed'])" />
        <x-stat-card label="Total Lamaran" :value="$stats['applications']" icon="clipboard" tone="amber" class="sm:col-span-2" />
    </div>

    @php
        $seriesColors = ['bg-navy-800', 'bg-sky-400', 'bg-emerald-500'];
        $chartMax = max(1, ...array_merge(...array_values($chartSeries)));
        $statusTotal = max(1, $applicationStatuses->sum('total'));
        $statusHex = ['amber' => '#f59e0b', 'sky' => '#0ea5e9', 'green' => '#10b981', 'red' => '#ef4444'];
        $offset = 0;
        $gradientStops = $applicationStatuses->map(function ($item) use ($statusTotal, $statusHex, &$offset) {
            $start = $offset;
            $offset += $item['total'] / $statusTotal * 100;

            return $statusHex[$item['status']->color()].' '.$start.'% '.$offset.'%';
        })->implode(', ');
    @endphp

    <div class="mt-8 grid gap-6 xl:grid-cols-3">
        <div class="card p-6 xl:col-span-2">
            <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="font-semibold text-slate-900">Aktivitas 6 Bulan Terakhir</h2>
                <div class="flex flex-wrap gap-4 text-xs text-slate-600">
                    @foreach (array_keys($chartSeries) as $index => $label)
                        <span class="flex items-center gap-1.5"><span class="size-3 rounded-sm {{ $seriesColors[$index] }}"></span> {{ $label }}</span>
                    @endforeach
                </div>
            </div>

            <div class="flex h-64 items-end gap-2 border-b border-l border-slate-200 pl-2 sm:gap-4" role="img" aria-label="Grafik aktivitas bulanan">
                @foreach ($chartMonths as $monthIndex => $month)
                    <div class="flex h-full flex-1 flex-col justify-end">
                        <div class="flex h-full items-end justify-center gap-0.5 sm:gap-1">
                            @foreach (array_values($chartSeries) as $seriesIndex => $values)
                                @php($value = $values[$monthIndex])
                                <div class="group relative w-full max-w-5 rounded-t {{ $seriesColors[$seriesIndex] }} transition hover:opacity-80"
                                    style="height: {{ max(2, $value / $chartMax * 100) }}%">
                                    <span class="pointer-events-none absolute -top-7 left-1/2 z-10 hidden -translate-x-1/2 rounded bg-slate-900 px-1.5 py-0.5 text-[10px] whitespace-nowrap text-white group-hover:block">{{ $value }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="flex gap-2 pt-2 pl-2 sm:gap-4">
                @foreach ($chartMonths as $month)
                    <span class="flex-1 text-center text-[11px] text-slate-500">{{ $month }}</span>
                @endforeach
            </div>
        </div>

        <div class="card p-6">
            <h2 class="mb-6 font-semibold text-slate-900">Status Lamaran</h2>
            <div class="mx-auto size-44 rounded-full" style="background: conic-gradient({{ $applicationStatuses->sum('total') ? $gradientStops : '#e2e8f0 0% 100%' }})">
                <div class="flex size-full items-center justify-center">
                    <div class="flex size-28 flex-col items-center justify-center rounded-full bg-white">
                        <span class="text-2xl font-bold text-slate-900">{{ $applicationStatuses->sum('total') }}</span>
                        <span class="text-xs text-slate-500">lamaran</span>
                    </div>
                </div>
            </div>
            <ul class="mt-6 space-y-2 text-sm">
                @foreach ($applicationStatuses as $item)
                    <li class="flex items-center justify-between">
                        <span class="flex items-center gap-2 text-slate-600">
                            <span class="size-3 rounded-full" style="background: {{ $statusHex[$item['status']->color()] }}"></span>
                            {{ $item['status']->label() }}
                        </span>
                        <span class="font-semibold text-slate-900">{{ $item['total'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <div class="card p-6">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">Pengguna Terbaru</h2>
                <a href="{{ route('admin.users.index') }}" class="text-sm font-medium text-navy-700 hover:underline">Kelola</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($latestUsers as $user)
                    <a href="{{ route('admin.users.show', $user) }}" class="flex items-center gap-3 py-3 hover:bg-slate-50/60">
                        <x-avatar :initials="$user->initials()" size="size-9" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-900">{{ $user->name }}</p>
                            <p class="truncate text-xs text-slate-500">{{ $user->email }}</p>
                        </div>
                        <x-badge :color="$user->role->color()">{{ $user->role->label() }}</x-badge>
                    </a>
                @empty
                    <x-empty-state icon="users" title="Belum ada pengguna" />
                @endforelse
            </div>
        </div>

        <div class="card p-6">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">Lowongan Terbaru</h2>
                <a href="{{ route('admin.jobs.index') }}" class="text-sm font-medium text-navy-700 hover:underline">Kelola</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($latestJobs as $job)
                    <a href="{{ route('admin.jobs.show', $job) }}" class="flex items-center gap-3 py-3 hover:bg-slate-50/60">
                        <x-avatar :src="$job->company->logoUrl()" :initials="$job->company->initials()" size="size-9" rounded="rounded-lg" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-900">{{ $job->title }}</p>
                            <p class="truncate text-xs text-slate-500">{{ $job->company->name }}</p>
                        </div>
                        <x-badge :color="$job->status->color()">{{ $job->status->label() }}</x-badge>
                    </a>
                @empty
                    <x-empty-state icon="briefcase" title="Belum ada lowongan" />
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.dashboard>
