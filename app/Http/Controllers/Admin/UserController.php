<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * List users with search and role filter.
     */
    public function index(Request $request): View
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(UserRole::class)],
            'active' => ['nullable', Rule::in(['1', '0'])],
        ]);

        return view('admin.users.index', [
            'users' => User::query()
                ->when($request->string('q')->toString(), fn ($query, string $keyword) => $query
                    ->where(fn ($query) => $query->where('name', 'like', "%{$keyword}%")->orWhere('email', 'like', "%{$keyword}%")))
                ->when($request->enum('role', UserRole::class), fn ($query, UserRole $role) => $query->where('role', $role))
                ->when($request->filled('active'), fn ($query) => $query->where('is_active', $request->boolean('active')))
                ->latest()
                ->paginate(15)
                ->withQueryString(),
            'roles' => UserRole::options(),
        ]);
    }

    /**
     * Show user details.
     */
    public function show(User $user): View
    {
        $user->load(['profile', 'company', 'cv'])->loadCount(['applications', 'educations', 'skills', 'workExperiences']);

        return view('admin.users.show', [
            'user' => $user,
            'recentApplications' => $user->applications()->with('jobListing.company')->latest()->take(5)->get(),
            'companyJobsCount' => $user->company?->jobListings()->count() ?? 0,
        ]);
    }

    /**
     * Activate or deactivate a user account.
     */
    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', 'Akun '.$user->name.' berhasil '.($user->is_active ? 'diaktifkan' : 'dinonaktifkan').'.');
    }
}
