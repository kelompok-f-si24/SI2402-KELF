<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_pages_render(): void
    {
        $job = JobListing::factory()->create();
        Application::factory()->for($job)->create();

        $this->actingAs($this->admin);

        foreach ([
            route('admin.dashboard'), route('admin.users.index'), route('admin.users.show', $job->company->user),
            route('admin.companies.index'), route('admin.companies.show', $job->company),
            route('admin.jobs.index'), route('admin.jobs.show', $job),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_dashboard_shows_platform_statistics(): void
    {
        User::factory()->jobSeeker()->count(3)->create();
        JobListing::factory()->count(2)->create();
        JobListing::factory()->closed()->create();

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('Monitoring Sistem')
            ->assertSee('Aktivitas 6 Bulan Terakhir')
            ->assertViewHas('stats', fn (array $stats) => $stats['seekers'] === 3
                && $stats['employers'] === 3
                && $stats['companies'] === 3
                && $stats['activeJobs'] === 2
                && $stats['closedJobs'] === 1);
    }

    public function test_admin_can_search_and_filter_users(): void
    {
        User::factory()->jobSeeker()->create(['name' => 'Budi Pencari']);
        User::factory()->employer()->create(['name' => 'Sari Rekruter']);

        $this->actingAs($this->admin);
        $this->get(route('admin.users.index', ['q' => 'Budi']))->assertSee('Budi Pencari')->assertDontSee('Sari Rekruter');
        $this->get(route('admin.users.index', ['role' => 'employer']))->assertSee('Sari Rekruter')->assertDontSee('Budi Pencari');
    }

    public function test_admin_can_deactivate_and_activate_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->patch(route('admin.users.toggle', $user))->assertSessionHas('success');
        $this->assertFalse($user->fresh()->is_active);

        $this->patch(route('admin.users.toggle', $user))->assertSessionHas('success');
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.users.toggle', $this->admin))->assertSessionHas('error');
        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_admin_can_verify_and_delete_companies(): void
    {
        $company = Company::factory()->create(['is_verified' => false]);
        JobListing::factory()->for($company)->create();

        $this->actingAs($this->admin)->patch(route('admin.companies.verify', $company))->assertSessionHas('success');
        $this->assertTrue($company->fresh()->is_verified);

        $this->delete(route('admin.companies.destroy', $company))->assertRedirect(route('admin.companies.index'));
        $this->assertModelMissing($company);
        $this->assertSame(0, JobListing::count());
    }

    public function test_admin_can_moderate_job_status_and_delete(): void
    {
        $job = JobListing::factory()->create();

        $this->actingAs($this->admin)->patch(route('admin.jobs.status', $job), ['status' => 'closed'])->assertSessionHas('success');
        $this->assertSame(JobStatus::Closed, $job->fresh()->status);

        $this->patch(route('admin.jobs.status', $job), ['status' => 'invalid'])->assertSessionHasErrors('status');

        $this->delete(route('admin.jobs.destroy', $job))->assertRedirect(route('admin.jobs.index'));
        $this->assertModelMissing($job);
    }

    public function test_non_admin_cannot_moderate(): void
    {
        $employer = User::factory()->employer()->create();
        $job = JobListing::factory()->create();

        $this->actingAs($employer)->patch(route('admin.jobs.status', $job), ['status' => 'closed'])->assertForbidden();
        $this->actingAs($employer)->delete(route('admin.companies.destroy', $job->company))->assertForbidden();
    }
}
