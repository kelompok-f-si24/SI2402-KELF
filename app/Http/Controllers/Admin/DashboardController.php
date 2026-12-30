<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Show platform-wide statistics and activity charts.
     */
    public function __invoke(): View
    {
        $roleCounts = User::selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');
        $applicationCounts = Application::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $months = collect(range(5, 0))->map(fn (int $offset) => now()->startOfMonth()->subMonths($offset));

        return view('admin.dashboard', [
            'stats' => [
                'users' => $roleCounts->sum(),
                'seekers' => $roleCounts[UserRole::JobSeeker->value] ?? 0,
                'employers' => $roleCounts[UserRole::Employer->value] ?? 0,
                'companies' => Company::count(),
                'activeJobs' => JobListing::where('status', JobStatus::Active)->count(),
                'closedJobs' => JobListing::where('status', JobStatus::Closed)->count(),
                'applications' => $applicationCounts->sum(),
            ],
            'chartMonths' => $months->map(fn (Carbon $month) => $month->translatedFormat('M Y')),
            'chartSeries' => [
                'Pengguna Baru' => $this->monthlyCounts(User::class, $months),
                'Lowongan Baru' => $this->monthlyCounts(JobListing::class, $months),
                'Lamaran Masuk' => $this->monthlyCounts(Application::class, $months),
            ],
            'applicationStatuses' => collect(ApplicationStatus::cases())->map(fn (ApplicationStatus $status) => [
                'status' => $status,
                'total' => $applicationCounts[$status->value] ?? 0,
            ]),
            'latestUsers' => User::latest()->take(5)->get(),
            'latestJobs' => JobListing::with('company')->latest()->take(5)->get(),
        ]);
    }

    /**
     * Count records created in each month of the window.
     *
     * @param  class-string<Model>  $model
     * @param  Collection<int, Carbon>  $months
     * @return array<int, int>
     */
    private function monthlyCounts(string $model, Collection $months): array
    {
        $createdDates = $model::query()
            ->where('created_at', '>=', $months->first())
            ->pluck('created_at');

        return $months->map(fn (Carbon $month) => $createdDates
            ->filter(fn (Carbon $date) => $date->isSameMonth($month))
            ->count())
            ->all();
    }
}
