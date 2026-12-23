<?php

namespace App\Http\Controllers\Employer;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicantController extends Controller
{
    /**
     * List applicants for the company's listings.
     */
    public function index(Request $request): View
    {
        $company = $request->user()->company;

        $request->validate([
            'job' => ['nullable', 'integer', Rule::exists('job_listings', 'id')->where('company_id', $company->id)],
            'status' => ['nullable', Rule::enum(ApplicationStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return view('employer.applicants.index', [
            'applications' => $company->applications()
                ->with(['user.profile', 'jobListing'])
                ->when($request->integer('job'), fn ($query, int $jobId) => $query->where('job_listing_id', $jobId))
                ->when($request->enum('status', ApplicationStatus::class), fn ($query, ApplicationStatus $status) => $query->where('applications.status', $status))
                ->when($request->string('q')->toString(), fn ($query, string $keyword) => $query->whereHas('user', fn ($query) => $query
                    ->where('name', 'like', "%{$keyword}%")->orWhere('email', 'like', "%{$keyword}%")))
                ->latest('applications.created_at')
                ->paginate(10)
                ->withQueryString(),
            'jobOptions' => $company->jobListings()->orderBy('title')->pluck('title', 'id'),
            'statuses' => ApplicationStatus::options(),
        ]);
    }

    /**
     * Show a candidate's full profile for one application.
     */
    public function show(Application $application): View
    {
        Gate::authorize('update', $application);

        $application->load([
            'jobListing',
            'user.profile',
            'user.educations' => fn ($query) => $query->orderByDesc('start_year'),
            'user.skills',
            'user.workExperiences' => fn ($query) => $query->orderByDesc('start_date'),
        ]);

        return view('employer.applicants.show', [
            'application' => $application,
            'candidate' => $application->user,
            'statuses' => ApplicationStatus::options(),
        ]);
    }

    /**
     * Update the application status so the candidate knows the selection progress.
     */
    public function updateStatus(Request $request, Application $application): RedirectResponse
    {
        Gate::authorize('update', $application);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(ApplicationStatus::class)],
        ]);

        $application->update([
            'status' => $validated['status'],
            'status_updated_at' => now(),
        ]);

        return back()->with('success', 'Status lamaran '.$application->user->name.' berhasil diubah menjadi '.$application->status->label().'.');
    }

    /**
     * Download the CV submitted with the application.
     */
    public function downloadCv(Application $application): StreamedResponse|RedirectResponse
    {
        Gate::authorize('update', $application);

        if (! $application->cv_path || ! Storage::disk('local')->exists($application->cv_path)) {
            return back()->with('error', 'File CV kandidat tidak ditemukan.');
        }

        return Storage::disk('local')->download($application->cv_path, $application->cv_original_name ?? 'CV.pdf');
    }
}
