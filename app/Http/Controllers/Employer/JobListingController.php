<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmploymentType;
use App\Enums\JobCategory;
use App\Enums\JobStatus;
use App\Enums\WorkSystem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employer\JobListingRequest;
use App\Models\JobListing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JobListingController extends Controller
{
    /**
     * List the company's job listings.
     */
    public function index(Request $request): View
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(JobStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return view('employer.jobs.index', [
            'jobs' => $request->user()->company->jobListings()
                ->withCount('applications')
                ->when($request->enum('status', JobStatus::class), fn ($query, JobStatus $status) => $query->where('status', $status))
                ->when($request->string('q')->toString(), fn ($query, string $keyword) => $query->where('title', 'like', "%{$keyword}%"))
                ->latest()
                ->paginate(10)
                ->withQueryString(),
            'statuses' => JobStatus::options(),
        ]);
    }

    public function create(): View
    {
        return view('employer.jobs.create', $this->formOptions());
    }

    /**
     * Publish a new job listing.
     */
    public function store(JobListingRequest $request): RedirectResponse
    {
        $request->user()->company->jobListings()->create([
            ...$request->validated(),
            'status' => JobStatus::Active,
            'published_at' => now(),
        ]);

        return redirect()->route('employer.jobs.index')->with('success', 'Lowongan berhasil dipublikasikan.');
    }

    public function edit(JobListing $jobListing): View
    {
        Gate::authorize('update', $jobListing);

        return view('employer.jobs.edit', ['job' => $jobListing, ...$this->formOptions()]);
    }

    public function update(JobListingRequest $request, JobListing $jobListing): RedirectResponse
    {
        Gate::authorize('update', $jobListing);

        $jobListing->update($request->validated());

        return redirect()->route('employer.jobs.index')->with('success', 'Lowongan berhasil diperbarui.');
    }

    /**
     * Close a listing so it no longer accepts applications.
     */
    public function close(JobListing $jobListing): RedirectResponse
    {
        Gate::authorize('update', $jobListing);

        $jobListing->update(['status' => JobStatus::Closed]);

        return back()->with('success', 'Lowongan "'.$jobListing->title.'" berhasil ditutup.');
    }

    /**
     * Reopen a closed listing.
     */
    public function reopen(JobListing $jobListing): RedirectResponse
    {
        Gate::authorize('update', $jobListing);

        if ($jobListing->deadline->isPast() && ! $jobListing->deadline->isToday()) {
            return redirect()->route('employer.jobs.edit', $jobListing)
                ->with('error', 'Batas akhir lamaran sudah lewat. Perbarui tanggalnya sebelum membuka kembali lowongan.');
        }

        $jobListing->update(['status' => JobStatus::Active]);

        return back()->with('success', 'Lowongan "'.$jobListing->title.'" dibuka kembali.');
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function formOptions(): array
    {
        return [
            'categories' => JobCategory::options(),
            'employmentTypes' => EmploymentType::options(),
            'workSystems' => WorkSystem::options(),
        ];
    }
}
