<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployerApplicantStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $employer;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employer = User::factory()->employer()->create();
        $company = Company::factory()->for($this->employer)->create();
        $job = JobListing::factory()->for($company)->create();
        $this->application = Application::factory()->for($job)->create();
    }

    public function test_employer_can_update_application_status(): void
    {
        $showUrl = route('employer.applicants.show', $this->application);

        $response = $this->actingAs($this->employer)
            ->from($showUrl)
            ->patch(route('employer.applicants.status', $this->application), [
                'status' => ApplicationStatus::Processing->value,
            ]);

        $response->assertRedirect($showUrl)->assertSessionHas('success');

        $this->application->refresh();
        $this->assertSame(ApplicationStatus::Processing, $this->application->status);
        $this->assertNotNull($this->application->status_updated_at);
    }

    public function test_employer_can_select_every_available_status(): void
    {
        foreach (ApplicationStatus::cases() as $status) {
            $this->actingAs($this->employer)
                ->patch(route('employer.applicants.status', $this->application), [
                    'status' => $status->value,
                ])
                ->assertSessionHas('success');

            $this->application->refresh();
            $this->assertSame($status, $this->application->status);
            $this->assertNotNull($this->application->status_updated_at);
        }
    }

    public function test_invalid_status_is_rejected_and_not_saved(): void
    {
        $this->actingAs($this->employer)
            ->patch(route('employer.applicants.status', $this->application), [
                'status' => 'hired',
            ])
            ->assertSessionHasErrors('status');

        $this->application->refresh();
        $this->assertSame(ApplicationStatus::Pending, $this->application->status);
        $this->assertNull($this->application->status_updated_at);
    }

    public function test_other_employer_cannot_update_application_status(): void
    {
        $otherEmployer = User::factory()->employer()->create();
        Company::factory()->for($otherEmployer)->create();
        $originalStatus = $this->application->status;

        $this->actingAs($otherEmployer)
            ->patch(route('employer.applicants.status', $this->application), [
                'status' => ApplicationStatus::Rejected->value,
            ])
            ->assertForbidden();

        $this->application->refresh();
        $this->assertSame($originalStatus, $this->application->status);
    }

    public function test_job_seeker_cannot_update_application_status(): void
    {
        $this->actingAs($this->application->user)
            ->patch(route('employer.applicants.status', $this->application), [
                'status' => ApplicationStatus::Passed->value,
            ])
            ->assertForbidden();

        $this->application->refresh();
        $this->assertSame(ApplicationStatus::Pending, $this->application->status);
    }

    public function test_seeker_sees_updated_status_on_application_detail(): void
    {
        $this->actingAs($this->employer)
            ->patch(route('employer.applicants.status', $this->application), [
                'status' => ApplicationStatus::Passed->value,
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->application->user)
            ->get(route('seeker.applications.show', $this->application))
            ->assertOk()
            ->assertSee('Lolos Seleksi')
            ->assertSee(ApplicationStatus::Passed->description())
            ->assertSee('Terakhir diperbarui');
    }
}
