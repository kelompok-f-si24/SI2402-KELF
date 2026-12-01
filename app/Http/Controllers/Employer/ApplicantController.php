<?php

namespace App\Http\Controllers\Employer;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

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
}
