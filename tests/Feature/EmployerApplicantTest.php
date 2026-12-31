<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\EducationLevel;
use App\Enums\EmploymentType;
use App\Enums\SkillLevel;
use App\Enums\SkillType;
use App\Models\Application;
use App\Models\Company;
use App\Models\Education;
use App\Models\JobListing;
use App\Models\JobSeekerProfile;
use App\Models\Skill;
use App\Models\User;
use App\Models\WorkExperience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * White-Box & Feature Testing: Fitur Melihat Daftar Pelamar (Employer)
 *
 * User Story: Sebagai employer, saya ingin melihat daftar pelamar
 *             agar dapat meninjau kandidat yang mendaftar.
 *
 * Menguji:
 * - Controller: App\Http\Controllers\Employer\ApplicantController
 * - Policy: App\Policies\ApplicationPolicy
 * - Middleware: auth, role:employer, company.required
 * - Views: employer.dashboard, components.layouts.dashboard, employer.applicants.index, employer.applicants.show
 */
#[TestDox('Fitur Daftar Pelamar Employer')]
class EmployerApplicantTest extends TestCase
{
    use RefreshDatabase;

    private User $employer;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employer = User::factory()->employer()->create([
            'name' => 'HRD PT Lokerin',
        ]);

        $this->company = Company::factory()->for($this->employer)->create([
            'name' => 'PT Lokerin Sejahtera',
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-01: Employer dapat mengakses halaman daftar pelamar melalui dashboard atau menu navigasi
    // ─────────────────────────────────────────────────────────────

    #[TestDox('AC-01: Dashboard dan menu navigasi menyediakan tautan ke halaman daftar pelamar')]
    public function test_ac01_employer_can_access_applicants_from_dashboard_and_navigation(): void
    {
        $dashboardResponse = $this->actingAs($this->employer)
            ->get(route('employer.dashboard'));

        $dashboardResponse->assertOk()
            ->assertViewIs('employer.dashboard')
            ->assertSee(route('employer.applicants.index'))
            ->assertSee('Daftar Pelamar')
            ->assertSee('Total Pelamar')
            ->assertSee('Lihat semua');

        $applicantsResponse = $this->actingAs($this->employer)
            ->get(route('employer.applicants.index'));

        $applicantsResponse->assertOk()
            ->assertViewIs('employer.applicants.index')
            ->assertSee('Daftar Pelamar');
    }

    #[TestDox('AC-01 (Edge Case): Employer tanpa profil perusahaan diarahkan untuk melengkapi profil perusahaan')]
    public function test_ac01_employer_without_company_is_redirected_by_company_required_middleware(): void
    {
        $employerWithoutCompany = User::factory()->employer()->create();

        $this->actingAs($employerWithoutCompany)
            ->get(route('employer.applicants.index'))
            ->assertRedirect(route('employer.company.edit'))
            ->assertSessionHas('error', 'Lengkapi profil perusahaan terlebih dahulu sebelum mengelola lowongan.');
    }

    // ─────────────────────────────────────────────────────────────
    // AC-02: Sistem menampilkan daftar kandidat yang melamar pada lowongan milik employer yang login
    // ─────────────────────────────────────────────────────────────

    #[TestDox('AC-02: Menampilkan daftar kandidat yang melamar pada lowongan milik employer yang login')]
    public function test_ac02_displays_applicants_for_logged_in_employers_job_listings_only(): void
    {
        $myJob = JobListing::factory()->for($this->company)->create(['title' => 'Backend Laravel Developer']);
        $myCandidate = User::factory()->jobSeeker()->create(['name' => 'Andi Pelamar Saya']);
        Application::factory()->for($myJob)->for($myCandidate)->create();

        // Lowongan dan pelamar milik employer lain tidak boleh muncul
        $otherCompany = Company::factory()->create();
        $otherJob = JobListing::factory()->for($otherCompany)->create(['title' => 'Lowongan Perusahaan Lain']);
        $otherCandidate = User::factory()->jobSeeker()->create(['name' => 'Rina Pelamar Lain']);
        Application::factory()->for($otherJob)->for($otherCandidate)->create();

        $response = $this->actingAs($this->employer)
            ->get(route('employer.applicants.index'));

        $response->assertOk()
            ->assertViewHas('applications', function ($applications) use ($myCandidate, $otherCandidate) {
                $applicantNames = $applications->pluck('user.name')->all();

                return in_array($myCandidate->name, $applicantNames, true)
                    && ! in_array($otherCandidate->name, $applicantNames, true);
            })
            ->assertSee('Andi Pelamar Saya')
            ->assertDontSee('Rina Pelamar Lain');
    }

    // ─────────────────────────────────────────────────────────────
    // AC-03: Informasi dasar pelamar (nama, foto profil, posisi yang dilamar, tanggal melamar)
    // ─────────────────────────────────────────────────────────────

    #[TestDox('AC-03: Menampilkan nama, foto profil, posisi yang dilamar, dan tanggal melamar')]
    public function test_ac03_displays_applicant_basic_information_including_photo_or_initials(): void
    {
        $job = JobListing::factory()->for($this->company)->create([
            'title' => 'UI/UX Designer',
        ]);

        // Kandidat dengan foto profil
        $candidateWithPhoto = User::factory()->jobSeeker()->create([
            'name' => 'Siti Nurhaliza',
            'email' => 'siti@example.com',
        ]);
        JobSeekerProfile::factory()->for($candidateWithPhoto)->create([
            'photo' => 'photos/siti-avatar.jpg',
        ]);

        $appliedAt = now()->subDays(2);
        $applicationWithPhoto = Application::factory()->for($job)->for($candidateWithPhoto)->create([
            'status' => ApplicationStatus::Pending,
            'created_at' => $appliedAt,
        ]);

        // Kandidat tanpa foto profil (menampilkan inisial)
        $candidateWithoutPhoto = User::factory()->jobSeeker()->create([
            'name' => 'Budi Pratama',
            'email' => 'budi.pratama@example.com',
        ]);
        Application::factory()->for($job)->for($candidateWithoutPhoto)->create([
            'created_at' => $appliedAt,
        ]);

        $response = $this->actingAs($this->employer)
            ->get(route('employer.applicants.index'));

        $response->assertOk()
            ->assertSee('Siti Nurhaliza')
            ->assertSee('siti@example.com')
            ->assertSee($candidateWithPhoto->avatarUrl())
            ->assertSee('UI/UX Designer')
            ->assertSee($applicationWithPhoto->created_at->translatedFormat('d M Y'))
            ->assertSee('Budi Pratama')
            ->assertSee('BP');
    }

    // ─────────────────────────────────────────────────────────────
    // AC-04: Melihat daftar pelamar berdasarkan lowongan pekerjaan yang dipilih
    // ─────────────────────────────────────────────────────────────

    #[TestDox('AC-04: Employer dapat memfilter daftar pelamar berdasarkan lowongan pekerjaan yang dipilih')]
    public function test_ac04_employer_can_filter_applicants_by_selected_job_listing(): void
    {
        $jobBackend = JobListing::factory()->for($this->company)->create(['title' => 'Backend Engineer']);
        $jobFrontend = JobListing::factory()->for($this->company)->create(['title' => 'Frontend Engineer']);

        $backendApplicant = User::factory()->jobSeeker()->create(['name' => 'Pelamar Backend']);
        $frontendApplicant = User::factory()->jobSeeker()->create(['name' => 'Pelamar Frontend']);

        Application::factory()->for($jobBackend)->for($backendApplicant)->create();
        Application::factory()->for($jobFrontend)->for($frontendApplicant)->create();

        $response = $this->actingAs($this->employer)
            ->get(route('employer.applicants.index', ['job' => $jobBackend->id]));

        $response->assertOk()
            ->assertSessionHasNoErrors()
            ->assertViewHas('jobOptions', function ($jobOptions) use ($jobBackend, $jobFrontend) {
                return $jobOptions->has($jobBackend->id) && $jobOptions->has($jobFrontend->id);
            })
            ->assertSee('Pelamar Backend')
            ->assertDontSee('Pelamar Frontend');
    }

    // ─────────────────────────────────────────────────────────────
    // AC-05: Employer dapat melihat detail informasi kandidat dari daftar pelamar
    // ─────────────────────────────────────────────────────────────

    #[TestDox('AC-05: Daftar pelamar menyediakan tautan ke halaman detail kandidat yang menampilkan profil lengkap')]
    public function test_ac05_employer_can_view_candidate_details_from_applicants_list(): void
    {
        $job = JobListing::factory()->for($this->company)->create(['title' => 'Full Stack Developer']);
        $candidate = User::factory()->jobSeeker()->create([
            'name' => 'Dewi Lestari',
            'email' => 'dewi@example.com',
            'phone' => '081298765432',
        ]);

        JobSeekerProfile::factory()->for($candidate)->create([
            'domicile' => 'Bandung',
            'summary' => 'Berpengalaman membangun aplikasi web skala menengah.',
        ]);
        Education::factory()->for($candidate)->create([
            'institution' => 'Institut Teknologi Bandung',
            'level' => EducationLevel::S1,
            'major' => 'Informatika',
        ]);
        WorkExperience::factory()->for($candidate)->create([
            'company_name' => 'PT Karya Digital',
            'position' => 'Software Engineer',
            'employment_type' => EmploymentType::FullTime,
        ]);
        Skill::factory()->for($candidate)->create([
            'name' => 'Laravel',
            'type' => SkillType::Hard,
            'level' => SkillLevel::Advanced,
        ]);

        $application = Application::factory()->for($job)->for($candidate)->create([
            'cover_letter' => 'Saya sangat tertarik bergabung dengan tim engineering.',
        ]);

        // Pastikan link detail kandidat tersedia di daftar pelamar
        $this->actingAs($this->employer)
            ->get(route('employer.applicants.index'))
            ->assertOk()
            ->assertSee(route('employer.applicants.show', $application));

        // Buka halaman detail kandidat
        $detailResponse = $this->actingAs($this->employer)
            ->get(route('employer.applicants.show', $application));

        $detailResponse->assertOk()
            ->assertViewIs('employer.applicants.show')
            ->assertViewHas('application', $application)
            ->assertViewHas('candidate', $candidate)
            ->assertSee('Dewi Lestari')
            ->assertSee('dewi@example.com')
            ->assertSee('081298765432')
            ->assertSee('Bandung')
            ->assertSee('Berpengalaman membangun aplikasi web skala menengah.')
            ->assertSee('Institut Teknologi Bandung')
            ->assertSee('PT Karya Digital')
            ->assertSee('Laravel')
            ->assertSee('Saya sangat tertarik bergabung dengan tim engineering.');
    }

    // ─────────────────────────────────────────────────────────────
    // AC-06: Apabila belum terdapat pelamar, sistem menampilkan pesan bahwa belum ada pelamar
    // ─────────────────────────────────────────────────────────────

    #[TestDox('AC-06: Menampilkan pesan "Belum ada pelamar" ketika belum terdapat pelamar')]
    public function test_ac06_displays_empty_state_message_when_no_applicants_exist(): void
    {
        $emptyJob = JobListing::factory()->for($this->company)->create(['title' => 'Data Analyst']);

        // Kondisi 1: Perusahaan belum memiliki pelamar sama sekali
        $this->actingAs($this->employer)
            ->get(route('employer.applicants.index'))
            ->assertOk()
            ->assertSee('Belum ada pelamar')
            ->assertSee('Kandidat yang melamar lowongan Anda akan tampil di sini.');

        // Kondisi 2: Lowongan lain ada pelamarnya, tetapi lowongan yang dipilih belum memiliki pelamar
        $jobWithApplicant = JobListing::factory()->for($this->company)->create(['title' => 'QA Engineer']);
        Application::factory()->for($jobWithApplicant)->create();

        $this->actingAs($this->employer)
            ->get(route('employer.applicants.index', ['job' => $emptyJob->id]))
            ->assertOk()
            ->assertSee('Belum ada pelamar');
    }

    // ─────────────────────────────────────────────────────────────
    // AC-07: Menolak akses apabila employer mencoba mengakses daftar/detail pelamar milik employer lain
    // ─────────────────────────────────────────────────────────────

    #[TestDox('AC-07: Menolak filter lowongan milik employer lain dan akses detail pelamar employer lain')]
    public function test_ac07_denies_access_to_another_employers_applicants(): void
    {
        $otherCompany = Company::factory()->create();
        $otherJob = JobListing::factory()->for($otherCompany)->create(['title' => 'Lowongan Rahasia']);
        $otherCandidate = User::factory()->jobSeeker()->create(['name' => 'Kandidat Perusahaan Lain']);
        $otherApplication = Application::factory()->for($otherJob)->for($otherCandidate)->create();

        // 1. Mencoba memfilter daftar pelamar menggunakan ID lowongan milik employer lain -> ditolak validasi Rule::exists
        $this->actingAs($this->employer)
            ->get(route('employer.applicants.index', ['job' => $otherJob->id]))
            ->assertSessionHasErrors(['job']);

        // 2. Mencoba melihat detail pelamar milik employer lain -> ditolak oleh ApplicationPolicy (403 Forbidden)
        $this->actingAs($this->employer)
            ->get(route('employer.applicants.show', $otherApplication))
            ->assertForbidden();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-08: Membatasi akses apabila pengguna belum login atau bukan employer
    // ─────────────────────────────────────────────────────────────

    #[TestDox('AC-08: Pengguna belum login (guest) dan pengguna bukan employer ditolak aksesnya')]
    public function test_ac08_restricts_access_for_guests_and_non_employer_users(): void
    {
        $job = JobListing::factory()->for($this->company)->create();
        $application = Application::factory()->for($job)->create();

        // 1. Guest diarahkan ke halaman login
        $this->get(route('employer.applicants.index'))
            ->assertRedirect(route('login'));

        $this->get(route('employer.applicants.show', $application))
            ->assertRedirect(route('login'));

        // 2. Job seeker ditolak (403 Forbidden)
        $jobSeeker = User::factory()->jobSeeker()->create();

        $this->actingAs($jobSeeker)
            ->get(route('employer.applicants.index'))
            ->assertForbidden();

        $this->actingAs($jobSeeker)
            ->get(route('employer.applicants.show', $application))
            ->assertForbidden();

        // 3. Admin ditolak (403 Forbidden)
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('employer.applicants.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('employer.applicants.show', $application))
            ->assertForbidden();
    }
}
