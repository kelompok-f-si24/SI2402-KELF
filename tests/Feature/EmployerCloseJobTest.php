<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployerCloseJobTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Helper: Membuat Employer yang sudah memiliki Company.
     */
    private function createEmployerWithCompany(): User
    {
        $employer = User::factory()->employer()->create();

        Company::factory()->for($employer)->create();

        return $employer->fresh();
    }

    /**
     * AC-01: Employer dapat membuka halaman Kelola Lowongan.
     */
    public function test_employer_can_access_manage_jobs_page(): void
    {
        $employer = $this->createEmployerWithCompany();

        $this->actingAs($employer)
            ->get(route('employer.jobs.index'))
            ->assertOk();
    }

    /**
     * AC-01: Employer dapat melihat lowongan miliknya sendiri.
     */
    public function test_employer_can_view_own_job_listings(): void
    {
        $employer = $this->createEmployerWithCompany();

        JobListing::factory()->for($employer->company)->create([
            'title' => 'Frontend Developer',
        ]);

        $this->actingAs($employer)
            ->get(route('employer.jobs.index'))
            ->assertOk()
            ->assertSee('Frontend Developer');
    }

    /**
     * AC-01: Employer dapat memilih lowongan yang berstatus aktif.
     */
    public function test_active_job_is_available_to_be_closed(): void
    {
        $employer = $this->createEmployerWithCompany();

        JobListing::factory()->for($employer->company)->create([
            'title' => 'Backend Developer',
            'status' => JobStatus::Active,
        ]);

        $this->actingAs($employer)
            ->get(route('employer.jobs.index'))
            ->assertOk()
            ->assertSee('Backend Developer')
            ->assertSee('Tutup');
    }

    /**
     * AC-02: Employer dapat menutup lowongan miliknya sendiri.
     */
    public function test_employer_can_close_own_active_job(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $job));

        $this->assertDatabaseHas('job_listings', [
            'id' => $job->id,
            'status' => JobStatus::Closed->value,
        ]);
    }

    /**
     * AC-02: Status lowongan berubah menjadi Ditutup setelah tindakan dilakukan.
     */
    public function test_job_status_changes_to_closed(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $job));

        $job->refresh();

        $this->assertEquals(JobStatus::Closed, $job->status);
    }

    /**
     * AC-03: Halaman Kelola Lowongan menampilkan tombol Tutup
     * sebagai pemicu konfirmasi penutupan.
     */
    public function test_close_confirmation_trigger_is_displayed(): void
    {
        $employer = $this->createEmployerWithCompany();

        JobListing::factory()
            ->for($employer->company)
            ->create([
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->get(route('employer.jobs.index'))
            ->assertOk()
            ->assertSee('Tutup');
    }

    /**
     * AC-03: Jika employer tidak mengirimkan permintaan penutupan,
     * status lowongan tetap aktif.
     */
    public function test_job_remains_active_when_close_action_is_not_submitted(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'status' => JobStatus::Active,
            ]);

        // Employer hanya membuka halaman Kelola Lowongan.
        $this->actingAs($employer)
            ->get(route('employer.jobs.index'))
            ->assertOk();

        $this->assertDatabaseHas('job_listings', [
            'id' => $job->id,
            'status' => JobStatus::Active->value,
        ]);
    }

    /**
     * AC-04: Perubahan status lowongan tersimpan di database.
     */
    public function test_closed_status_is_saved_in_database(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $job));

        $this->assertDatabaseHas('job_listings', [
            'id' => $job->id,
            'status' => JobStatus::Closed->value,
        ]);
    }

    /**
     * AC-04: Data lowongan lainnya tidak berubah ketika status ditutup.
     */
    public function test_closing_job_does_not_change_other_job_information(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'title' => 'UI UX Designer',
                'location' => 'Jakarta',
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $job));

        $job->refresh();

        $this->assertEquals('UI UX Designer', $job->title);
        $this->assertEquals('Jakarta', $job->location);
        $this->assertEquals(JobStatus::Closed, $job->status);
    }

    /**
     * AC-05: Lowongan aktif dapat ditampilkan di katalog publik.
     */
    public function test_active_job_is_displayed_in_public_catalog(): void
    {
        $job = JobListing::factory()->create([
            'title' => 'Data Analyst',
            'status' => JobStatus::Active,
        ]);

        $this->get(route('jobs.index'))
            ->assertOk()
            ->assertSee('Data Analyst');
    }

    /**
     * AC-05: Lowongan yang sudah ditutup tidak muncul di katalog publik.
     */
    public function test_closed_job_is_removed_from_public_catalog(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'title' => 'Marketing Staff',
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $job));

        $this->flushSession();

        $this->get(route('jobs.index'))
            ->assertOk()
            ->assertDontSee('Marketing Staff');
    }

    /**
     * AC-05: Lowongan yang ditutup tidak muncul di katalog Job Seeker.
     */
    public function test_closed_job_is_not_displayed_in_seeker_catalog(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'title' => 'Graphic Designer',
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $job));

        $this->flushSession();

        $seeker = User::factory()->jobSeeker()->create();

        $this->actingAs($seeker)
            ->get(route('seeker.jobs.index'))
            ->assertOk()
            ->assertDontSee('Graphic Designer');
    }

    /**
     * AC-05: Sistem menolak lamaran baru untuk lowongan yang sudah ditutup.
     */
    public function test_closed_job_cannot_receive_new_application(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->closed()
            ->create();

        $seeker = User::factory()->jobSeeker()->create();

        $this->actingAs($seeker)
            ->post(route('seeker.applications.store', $job), [
                'cover_letter' => 'Saya tertarik dengan lowongan ini.',
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, Application::count());
    }

    /**
     * AC-06: Lowongan yang ditutup tetap muncul di halaman Kelola Lowongan.
     */
    public function test_closed_job_remains_visible_in_employer_manage_page(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'title' => 'Human Resource Staff',
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $job));

        $this->actingAs($employer)
            ->get(route('employer.jobs.index'))
            ->assertOk()
            ->assertSee('Human Resource Staff');
    }

    /**
     * AC-06: Data lowongan tidak dihapus dari database setelah ditutup.
     */
    public function test_closed_job_data_is_not_deleted(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'title' => 'Business Analyst',
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $job));

        $this->assertDatabaseHas('job_listings', [
            'id' => $job->id,
            'title' => 'Business Analyst',
            'status' => JobStatus::Closed->value,
        ]);
    }

    /**
     * AC-07: Sistem menampilkan notifikasi berhasil setelah lowongan ditutup.
     */
    public function test_success_notification_is_displayed_after_closing_job(): void
    {
        $employer = $this->createEmployerWithCompany();

        $job = JobListing::factory()
            ->for($employer->company)
            ->create([
                'status' => JobStatus::Active,
            ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $job))
            ->assertSessionHas('success');
    }

    /**
     * AC-07: Tidak ada notifikasi berhasil jika lowongan belum ditutup.
     */
    public function test_success_notification_is_not_displayed_without_closing_job(): void
    {
        $employer = $this->createEmployerWithCompany();

        $this->actingAs($employer)
            ->get(route('employer.jobs.index'))
            ->assertOk()
            ->assertSessionMissing('success');
    }

    /**
     * Extra: Pengguna yang belum login tidak dapat menutup lowongan.
     */
    public function test_guest_cannot_close_job(): void
    {
        $job = JobListing::factory()->create([
            'status' => JobStatus::Active,
        ]);

        $this->patch(route('employer.jobs.close', $job))
            ->assertRedirect(route('login'));
    }

    /**
     * Extra: Job Seeker tidak memiliki akses untuk menutup lowongan.
     */
    public function test_job_seeker_cannot_close_job(): void
    {
        $seeker = User::factory()->jobSeeker()->create();

        $job = JobListing::factory()->create([
            'status' => JobStatus::Active,
        ]);

        $this->actingAs($seeker)
            ->patch(route('employer.jobs.close', $job))
            ->assertForbidden();
    }

    /**
     * Extra: Employer tidak dapat menutup lowongan milik employer lain.
     */
    public function test_employer_cannot_close_another_employers_job(): void
    {
        $employer = $this->createEmployerWithCompany();

        $otherJob = JobListing::factory()->create([
            'status' => JobStatus::Active,
        ]);

        $this->actingAs($employer)
            ->patch(route('employer.jobs.close', $otherJob))
            ->assertForbidden();
    }
}
