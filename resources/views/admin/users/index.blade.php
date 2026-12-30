<x-layouts.dashboard title="Manajemen Pengguna">
    <x-page-header title="Manajemen Pengguna" subtitle="Awasi dan kelola seluruh akun di platform." />

    <form method="GET" class="card mb-6 grid gap-3 p-4 md:grid-cols-[1fr_12rem_12rem_auto]">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama atau email" maxlength="100" class="form-input">
        <select name="role" class="form-input" aria-label="Role">
            <option value="">Semua role</option>
            @foreach ($roles as $value => $label)
                <option value="{{ $value }}" @selected(request('role') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="active" class="form-input" aria-label="Status akun">
            <option value="">Semua status</option>
            <option value="1" @selected(request('active') === '1')>Aktif</option>
            <option value="0" @selected(request('active') === '0')>Nonaktif</option>
        </select>
        <button type="submit" class="btn btn-primary"><x-icon name="search" class="size-4" /> Cari</button>
    </form>

    <div class="card overflow-hidden">
        @if ($users->isEmpty())
            <x-empty-state icon="users" title="Pengguna tidak ditemukan" message="Coba ubah kata kunci atau filter." />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">Pengguna</th>
                            <th class="table-th">Telepon</th>
                            <th class="table-th">Role</th>
                            <th class="table-th">Status</th>
                            <th class="table-th">Terdaftar</th>
                            <th class="table-th text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($users as $user)
                            <tr class="hover:bg-slate-50/60">
                                <td class="table-td">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :initials="$user->initials()" size="size-9" />
                                        <div>
                                            <p class="font-medium text-slate-900">{{ $user->name }}</p>
                                            <p class="text-xs text-slate-500">{{ $user->email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="table-td">{{ $user->phone ?? '-' }}</td>
                                <td class="table-td"><x-badge :color="$user->role->color()">{{ $user->role->label() }}</x-badge></td>
                                <td class="table-td"><x-badge :color="$user->is_active ? 'green' : 'red'">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge></td>
                                <td class="table-td whitespace-nowrap">{{ $user->created_at->translatedFormat('d M Y') }}</td>
                                <td class="table-td">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.users.show', $user) }}" class="btn btn-secondary btn-sm"><x-icon name="eye" class="size-4" /> Detail</a>
                                        @unless ($user->is(auth()->user()))
                                            <button type="button" data-modal-open="toggle-user-{{ $user->id }}" @class(['btn btn-sm', 'bg-red-50 text-red-700 hover:bg-red-100' => $user->is_active, 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' => ! $user->is_active])>
                                                {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        @endunless
                                    </div>
                                    @unless ($user->is(auth()->user()))
                                        <x-confirm-modal :id="'toggle-user-'.$user->id" :action="route('admin.users.toggle', $user)" method="PATCH"
                                            :variant="$user->is_active ? 'danger' : 'primary'"
                                            :title="$user->is_active ? 'Nonaktifkan akun?' : 'Aktifkan akun?'"
                                            :message="$user->is_active ? $user->name.' tidak akan bisa login sampai akunnya diaktifkan kembali.' : $user->name.' akan dapat login kembali.'"
                                            :confirm-label="$user->is_active ? 'Ya, nonaktifkan' : 'Ya, aktifkan'" />
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-4 py-3">{{ $users->links() }}</div>
        @endif
    </div>
</x-layouts.dashboard>
