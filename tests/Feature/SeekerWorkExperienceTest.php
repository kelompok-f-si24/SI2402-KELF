<?php

namespace Tests\Feature;

use App\Enums\EmploymentType;
use App\Models\User;
use App\Models\WorkExperience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TF-11: Sebagai pencari kerja, saya ingin menambahkan pengalaman kerja
 * jika tersedia agar profil lebih informatif.
 */
class SeekerWorkExperienceTest extends TestCase
{
    use RefreshDatabase;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seeker = User::factory()->jobSeeker()->create();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-01: Penambahan pengalaman kerja dengan data valid
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_add_work_experience_with_valid_data(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Teknologi Nusantara',
                'position'        => 'Backend Developer',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2022-01-01',
                'end_date'        => '2024-01-01',
                'description'     => 'Mengembangkan aplikasi berbasis Laravel.',
            ]);

        $response->assertRedirect(route('seeker.experiences.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('work_experiences', [
            'user_id'         => $this->seeker->id,
            'company_name'    => 'PT Teknologi Nusantara',
            'position'        => 'Backend Developer',
            'employment_type' => EmploymentType::FullTime->value,
        ]);

        $experience = WorkExperience::first();
        $this->assertSame('2022-01-01', $experience->start_date->format('Y-m-d'));
        $this->assertSame('2024-01-01', $experience->end_date->format('Y-m-d'));
        $this->assertSame('Mengembangkan aplikasi berbasis Laravel.', $experience->description);
    }

    public function test_work_experience_is_associated_to_the_correct_user(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();

        $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Milik Saya',
                'position'        => 'Developer',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2021-01-01',
                'end_date'        => '2022-01-01',
            ]);

        $this->assertDatabaseHas('work_experiences', [
            'user_id'      => $this->seeker->id,
            'company_name' => 'PT Milik Saya',
        ]);

        $this->assertDatabaseMissing('work_experiences', [
            'user_id'      => $otherSeeker->id,
            'company_name' => 'PT Milik Saya',
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-02: Penambahan lebih dari satu pengalaman kerja
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_add_multiple_work_experiences(): void
    {
        $experiences = [
            [
                'company_name'    => 'PT Pertama',
                'position'        => 'Junior Developer',
                'employment_type' => EmploymentType::Internship->value,
                'start_date'      => '2020-01-01',
                'end_date'        => '2020-06-30',
            ],
            [
                'company_name'    => 'PT Kedua',
                'position'        => 'Mid Developer',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2021-01-01',
                'end_date'        => '2022-12-31',
            ],
            [
                'company_name'    => 'PT Ketiga',
                'position'        => 'Senior Developer',
                'employment_type' => EmploymentType::Contract->value,
                'start_date'      => '2023-01-01',
                'end_date'        => '2024-01-01',
            ],
        ];

        foreach ($experiences as $data) {
            $this->actingAs($this->seeker)
                ->post(route('seeker.experiences.store'), $data)
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(3, $this->seeker->workExperiences()->count());
    }

    // ─────────────────────────────────────────────────────────────
    // AC-03: Pengubahan dan penghapusan pengalaman kerja
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_update_own_work_experience(): void
    {
        $experience = WorkExperience::factory()->for($this->seeker)->create([
            'company_name'    => 'PT Lama',
            'position'        => 'Posisi Lama',
            'employment_type' => EmploymentType::PartTime->value,
            'start_date'      => '2021-01-01',
            'end_date'        => '2022-01-01',
        ]);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.experiences.update', $experience), [
                'company_name'    => 'PT Baru',
                'position'        => 'Posisi Baru',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2022-01-01',
                'end_date'        => '2023-01-01',
            ]);

        $response->assertRedirect(route('seeker.experiences.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('work_experiences', [
            'id'           => $experience->id,
            'company_name' => 'PT Baru',
            'position'     => 'Posisi Baru',
        ]);
    }

    public function test_seeker_can_delete_own_work_experience(): void
    {
        $experience = WorkExperience::factory()->for($this->seeker)->create();

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.experiences.destroy', $experience));

        $response->assertRedirect(route('seeker.experiences.index'));

        $this->assertDatabaseMissing('work_experiences', [
            'id' => $experience->id,
        ]);
    }

    public function test_seeker_cannot_update_another_users_work_experience(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        $experience  = WorkExperience::factory()->for($otherSeeker)->create([
            'company_name'    => 'PT Milik User Lain',
            'position'        => 'Posisi Asli',
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2021-01-01',
            'end_date'        => '2022-01-01',
        ]);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.experiences.update', $experience), [
                'company_name'    => 'PT Dimanipulasi',
                'position'        => 'Posisi Dicuri',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2021-01-01',
                'end_date'        => '2022-01-01',
            ]);

        $response->assertForbidden();

        $this->assertDatabaseHas('work_experiences', [
            'id'           => $experience->id,
            'company_name' => 'PT Milik User Lain',
        ]);
    }

    public function test_seeker_cannot_delete_another_users_work_experience(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        $experience  = WorkExperience::factory()->for($otherSeeker)->create();

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.experiences.destroy', $experience));

        $response->assertForbidden();

        $this->assertDatabaseHas('work_experiences', [
            'id' => $experience->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-04: Validasi tanggal selesai sebelum tanggal mulai
    // ─────────────────────────────────────────────────────────────

    public function test_work_experience_fails_when_end_date_is_before_start_date(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Test',
                'position'        => 'Developer',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2023-06-01',
                'end_date'        => '2022-01-01', // Sebelum start_date
            ]);

        $response->assertSessionHasErrors(['end_date']);

        $this->assertDatabaseMissing('work_experiences', [
            'user_id'      => $this->seeker->id,
            'company_name' => 'PT Test',
        ]);
    }

    public function test_work_experience_fails_when_start_date_is_in_the_future(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Test Masa Depan',
                'position'        => 'Developer',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => now()->addYear()->format('Y-m-d'),
            ]);

        $response->assertSessionHasErrors(['start_date']);
    }

    public function test_work_experience_end_date_equal_to_start_date_is_valid(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Test Sehari',
                'position'        => 'Developer',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2022-06-01',
                'end_date'        => '2022-06-01', // Sama dengan start_date, valid karena after_or_equal
            ]);

        $response->assertSessionHasNoErrors();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-05: Pengalaman kerja yang masih berlangsung (end_date kosong)
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_add_ongoing_work_experience_without_end_date(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Sedang Berjalan',
                'position'        => 'Senior Developer',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2023-01-01',
                // end_date tidak diisi (nullable)
            ]);

        $response->assertRedirect(route('seeker.experiences.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('work_experiences', [
            'user_id'      => $this->seeker->id,
            'company_name' => 'PT Sedang Berjalan',
            'end_date'     => null,
        ]);
    }

    public function test_ongoing_work_experience_period_method_shows_sekarang(): void
    {
        $experience = WorkExperience::factory()->for($this->seeker)->create([
            'start_date' => '2023-01-01',
            'end_date'   => null,
        ]);

        // Method period() harus mengandung kata 'Sekarang' untuk end_date null
        $this->assertStringContainsString('Sekarang', $experience->period());
    }

    public function test_completed_work_experience_period_method_shows_end_date(): void
    {
        $experience = WorkExperience::factory()->for($this->seeker)->create([
            'start_date' => '2021-01-01',
            'end_date'   => '2023-06-30',
        ]);

        // Method period() tidak mengandung 'Sekarang' jika ada end_date
        $this->assertStringNotContainsString('Sekarang', $experience->period());
    }

    // ─────────────────────────────────────────────────────────────
    // AC-06: Penyimpanan profil tanpa pengalaman kerja
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_have_profile_without_work_experience(): void
    {
        // Pastikan tabel kosong untuk user ini
        $this->assertSame(0, $this->seeker->workExperiences()->count());

        // Halaman daftar pengalaman kerja tetap bisa diakses meskipun kosong
        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.experiences.index'));

        $response->assertOk();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-07: Tampilan daftar pengalaman kerja
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_view_work_experience_list(): void
    {
        WorkExperience::factory()->for($this->seeker)->create(['company_name' => 'PT Alpha']);
        WorkExperience::factory()->for($this->seeker)->create(['company_name' => 'PT Beta']);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.experiences.index'));

        $response->assertOk()
            ->assertViewIs('seeker.experiences.index')
            ->assertSee('PT Alpha')
            ->assertSee('PT Beta');
    }

    public function test_work_experience_list_only_shows_current_users_experiences(): void
    {
        $otherSeeker    = User::factory()->jobSeeker()->create();
        $myExperience   = WorkExperience::factory()->for($this->seeker)->create(['company_name' => 'PT Milik Saya']);
        $otherExperience = WorkExperience::factory()->for($otherSeeker)->create(['company_name' => 'PT Milik Orang Lain']);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.experiences.index'));

        $response->assertOk()
            ->assertSee('PT Milik Saya')
            ->assertDontSee('PT Milik Orang Lain');
    }

    public function test_seeker_can_access_work_experience_edit_page(): void
    {
        $experience = WorkExperience::factory()->for($this->seeker)->create();

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.experiences.edit', $experience));

        $response->assertOk()
            ->assertViewIs('seeker.experiences.edit')
            ->assertViewHas('experience', $experience);
    }

    public function test_seeker_cannot_access_edit_page_for_another_users_experience(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        $experience  = WorkExperience::factory()->for($otherSeeker)->create();

        $this->actingAs($this->seeker)
            ->get(route('seeker.experiences.edit', $experience))
            ->assertForbidden();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-08: Pesan keberhasilan
    // ─────────────────────────────────────────────────────────────

    public function test_add_work_experience_shows_success_message(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Sukses',
                'position'        => 'Developer',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2022-01-01',
                'end_date'        => '2023-01-01',
            ]);

        $response->assertSessionHas('success', 'Pengalaman kerja berhasil ditambahkan.');
    }

    public function test_update_work_experience_shows_success_message(): void
    {
        $experience = WorkExperience::factory()->for($this->seeker)->create([
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2021-01-01',
            'end_date'        => '2022-01-01',
        ]);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.experiences.update', $experience), [
                'company_name'    => 'PT Diperbarui',
                'position'        => 'Senior Developer',
                'employment_type' => EmploymentType::Contract->value,
                'start_date'      => '2022-01-01',
                'end_date'        => '2023-01-01',
            ]);

        $response->assertSessionHas('success', 'Pengalaman kerja berhasil diperbarui.');
    }

    public function test_delete_work_experience_shows_success_message(): void
    {
        $experience = WorkExperience::factory()->for($this->seeker)->create();

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.experiences.destroy', $experience));

        $response->assertSessionHas('success', 'Pengalaman kerja berhasil dihapus.');
    }

    // ─────────────────────────────────────────────────────────────
    // Validasi field wajib
    // ─────────────────────────────────────────────────────────────

    public function test_work_experience_fails_when_company_name_is_empty(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => '',
                'position'        => 'Developer',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2022-01-01',
            ]);

        $response->assertSessionHasErrors(['company_name']);
    }

    public function test_work_experience_fails_when_position_is_empty(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Test',
                'position'        => '',
                'employment_type' => EmploymentType::FullTime->value,
                'start_date'      => '2022-01-01',
            ]);

        $response->assertSessionHasErrors(['position']);
    }

    public function test_work_experience_fails_when_employment_type_is_invalid(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Test',
                'position'        => 'Developer',
                'employment_type' => 'tipe_tidak_valid',
                'start_date'      => '2022-01-01',
            ]);

        $response->assertSessionHasErrors(['employment_type']);
    }

    public function test_work_experience_fails_when_start_date_is_missing(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), [
                'company_name'    => 'PT Test',
                'position'        => 'Developer',
                'employment_type' => EmploymentType::FullTime->value,
                // start_date tidak disertakan
            ]);

        $response->assertSessionHasErrors(['start_date']);
    }

    // ─────────────────────────────────────────────────────────────
    // Autentikasi & Otorisasi
    // ─────────────────────────────────────────────────────────────

    public function test_guest_cannot_view_work_experience_list(): void
    {
        $this->get(route('seeker.experiences.index'))
            ->assertRedirect(route('login'));
    }

    public function test_guest_cannot_add_work_experience(): void
    {
        $this->post(route('seeker.experiences.store'), [])
            ->assertRedirect(route('login'));
    }

    public function test_employer_cannot_access_work_experience_routes(): void
    {
        $employer = User::factory()->employer()->create();

        $this->actingAs($employer)
            ->get(route('seeker.experiences.index'))
            ->assertForbidden();
    }
}
