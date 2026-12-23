<?php

namespace Tests\Feature;

use App\Enums\EducationLevel;
use App\Models\Education;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TF-9: Sebagai pencari kerja, saya ingin menambahkan informasi pendidikan
 * agar perusahaan mengetahui latar belakang pendidikan saya.
 */
class SeekerEducationTest extends TestCase
{
    use RefreshDatabase;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seeker = User::factory()->jobSeeker()->create();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-01: Penambahan informasi pendidikan dengan data valid
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_add_education_with_valid_data(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Universitas Indonesia',
                'level'       => EducationLevel::S1->value,
                'major'       => 'Teknik Informatika',
                'start_year'  => 2018,
                'end_year'    => 2022,
            ]);

        $response->assertRedirect(route('seeker.educations.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('educations', [
            'user_id'     => $this->seeker->id,
            'institution' => 'Universitas Indonesia',
            'level'       => EducationLevel::S1->value,
            'major'       => 'Teknik Informatika',
            'start_year'  => 2018,
            'end_year'    => 2022,
        ]);
    }

    public function test_seeker_can_add_education_without_optional_fields(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'SMA Negeri 1 Jakarta',
                'level'       => EducationLevel::Sma->value,
                'start_year'  => 2015,
                // major dan end_year bersifat nullable
            ]);

        $response->assertRedirect(route('seeker.educations.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('educations', [
            'user_id'     => $this->seeker->id,
            'institution' => 'SMA Negeri 1 Jakarta',
            'level'       => EducationLevel::Sma->value,
            'major'       => null,
            'end_year'    => null,
        ]);
    }

    public function test_education_is_associated_to_the_correct_user(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();

        $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Universitas Gadjah Mada',
                'level'       => EducationLevel::S1->value,
                'start_year'  => 2017,
                'end_year'    => 2021,
            ]);

        $this->assertDatabaseHas('educations', [
            'user_id'     => $this->seeker->id,
            'institution' => 'Universitas Gadjah Mada',
        ]);

        $this->assertDatabaseMissing('educations', [
            'user_id'     => $otherSeeker->id,
            'institution' => 'Universitas Gadjah Mada',
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-02: Penambahan lebih dari satu riwayat pendidikan
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_add_multiple_educations(): void
    {
        $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'SMA Negeri 5 Bandung',
                'level'       => EducationLevel::Sma->value,
                'start_year'  => 2015,
                'end_year'    => 2018,
            ]);

        $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Institut Teknologi Bandung',
                'level'       => EducationLevel::S1->value,
                'major'       => 'Sistem Informasi',
                'start_year'  => 2018,
                'end_year'    => 2022,
            ]);

        $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Universitas Indonesia',
                'level'       => EducationLevel::S2->value,
                'major'       => 'Ilmu Komputer',
                'start_year'  => 2022,
                'end_year'    => 2024,
            ]);

        $this->assertSame(3, $this->seeker->educations()->count());
    }

    // ─────────────────────────────────────────────────────────────
    // AC-03: Pengubahan dan penghapusan informasi pendidikan
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_update_own_education(): void
    {
        $education = Education::factory()->for($this->seeker)->create([
            'institution' => 'Universitas Lama',
            'level'       => EducationLevel::S1->value,
            'start_year'  => 2018,
            'end_year'    => 2022,
        ]);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.educations.update', $education), [
                'institution' => 'Universitas Baru',
                'level'       => EducationLevel::S2->value,
                'major'       => 'Manajemen',
                'start_year'  => 2022,
                'end_year'    => 2024,
            ]);

        $response->assertRedirect(route('seeker.educations.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('educations', [
            'id'          => $education->id,
            'institution' => 'Universitas Baru',
            'level'       => EducationLevel::S2->value,
            'major'       => 'Manajemen',
            'start_year'  => 2022,
            'end_year'    => 2024,
        ]);
    }

    public function test_seeker_can_delete_own_education(): void
    {
        $education = Education::factory()->for($this->seeker)->create();

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.educations.destroy', $education));

        $response->assertRedirect(route('seeker.educations.index'));

        $this->assertDatabaseMissing('educations', [
            'id' => $education->id,
        ]);
    }

    public function test_seeker_cannot_update_another_users_education(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        $education   = Education::factory()->for($otherSeeker)->create([
            'institution' => 'Universitas Milik User Lain',
            'level'       => EducationLevel::S1->value,
            'start_year'  => 2018,
            'end_year'    => 2022,
        ]);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.educations.update', $education), [
                'institution' => 'Universitas Diubah',
                'level'       => EducationLevel::S1->value,
                'start_year'  => 2018,
                'end_year'    => 2022,
            ]);

        $response->assertForbidden();

        // Data tidak boleh berubah
        $this->assertDatabaseHas('educations', [
            'id'          => $education->id,
            'institution' => 'Universitas Milik User Lain',
        ]);
    }

    public function test_seeker_cannot_delete_another_users_education(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        $education   = Education::factory()->for($otherSeeker)->create();

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.educations.destroy', $education));

        $response->assertForbidden();

        $this->assertDatabaseHas('educations', [
            'id' => $education->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-04: Validasi tahun selesai yang lebih awal dari tahun mulai
    // ─────────────────────────────────────────────────────────────

    public function test_education_fails_when_end_year_is_before_start_year(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Universitas Test',
                'level'       => EducationLevel::S1->value,
                'start_year'  => 2020,
                'end_year'    => 2018, // Lebih awal dari start_year
            ]);

        $response->assertSessionHasErrors(['end_year']);

        $this->assertDatabaseMissing('educations', [
            'user_id'    => $this->seeker->id,
            'start_year' => 2020,
            'end_year'   => 2018,
        ]);
    }

    public function test_education_fails_when_institution_is_empty(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => '',
                'level'       => EducationLevel::S1->value,
                'start_year'  => 2018,
            ]);

        $response->assertSessionHasErrors(['institution']);
    }

    public function test_education_fails_when_level_is_invalid(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Universitas Test',
                'level'       => 'level_tidak_valid',
                'start_year'  => 2018,
            ]);

        $response->assertSessionHasErrors(['level']);
    }

    public function test_education_fails_when_start_year_is_missing(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Universitas Test',
                'level'       => EducationLevel::S1->value,
                // start_year tidak disertakan
            ]);

        $response->assertSessionHasErrors(['start_year']);
    }

    public function test_education_fails_when_start_year_is_before_1950(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Universitas Test',
                'level'       => EducationLevel::S1->value,
                'start_year'  => 1900,
            ]);

        $response->assertSessionHasErrors(['start_year']);
    }

    public function test_education_end_year_equal_to_start_year_is_valid(): void
    {
        // end_year sama dengan start_year (gte:start_year) harus valid
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Universitas Test',
                'level'       => EducationLevel::S1->value,
                'start_year'  => 2020,
                'end_year'    => 2020,
            ]);

        $response->assertSessionHasNoErrors();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-05: Tampilan riwayat pendidikan
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_view_education_list(): void
    {
        $education1 = Education::factory()->for($this->seeker)->create([
            'institution' => 'Universitas A',
        ]);
        $education2 = Education::factory()->for($this->seeker)->create([
            'institution' => 'Universitas B',
        ]);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.educations.index'));

        $response->assertOk()
            ->assertViewIs('seeker.educations.index')
            ->assertSee('Universitas A')
            ->assertSee('Universitas B');
    }

    public function test_education_list_only_shows_current_users_educations(): void
    {
        $otherSeeker    = User::factory()->jobSeeker()->create();
        $myEducation    = Education::factory()->for($this->seeker)->create(['institution' => 'Universitas Saya']);
        $otherEducation = Education::factory()->for($otherSeeker)->create(['institution' => 'Universitas Orang Lain']);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.educations.index'));

        $response->assertOk()
            ->assertSee('Universitas Saya')
            ->assertDontSee('Universitas Orang Lain');
    }

    public function test_seeker_can_access_education_edit_page(): void
    {
        $education = Education::factory()->for($this->seeker)->create();

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.educations.edit', $education));

        $response->assertOk()
            ->assertViewIs('seeker.educations.edit')
            ->assertViewHas('education', $education);
    }

    public function test_seeker_cannot_access_edit_page_for_another_users_education(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        $education   = Education::factory()->for($otherSeeker)->create();

        $this->actingAs($this->seeker)
            ->get(route('seeker.educations.edit', $education))
            ->assertForbidden();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-06: Pesan keberhasilan
    // ─────────────────────────────────────────────────────────────

    public function test_add_education_shows_success_message(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), [
                'institution' => 'Universitas Test',
                'level'       => EducationLevel::S1->value,
                'start_year'  => 2018,
                'end_year'    => 2022,
            ]);

        $response->assertSessionHas('success', 'Riwayat pendidikan berhasil ditambahkan.');
    }

    public function test_update_education_shows_success_message(): void
    {
        $education = Education::factory()->for($this->seeker)->create([
            'level'      => EducationLevel::S1->value,
            'start_year' => 2018,
            'end_year'   => 2022,
        ]);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.educations.update', $education), [
                'institution' => 'Universitas Diperbarui',
                'level'       => EducationLevel::S1->value,
                'start_year'  => 2018,
                'end_year'    => 2022,
            ]);

        $response->assertSessionHas('success', 'Riwayat pendidikan berhasil diperbarui.');
    }

    public function test_delete_education_shows_success_message(): void
    {
        $education = Education::factory()->for($this->seeker)->create();

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.educations.destroy', $education));

        $response->assertSessionHas('success', 'Riwayat pendidikan berhasil dihapus.');
    }

    // ─────────────────────────────────────────────────────────────
    // Autentikasi & Otorisasi
    // ─────────────────────────────────────────────────────────────

    public function test_guest_cannot_view_education_list(): void
    {
        $this->get(route('seeker.educations.index'))
            ->assertRedirect(route('login'));
    }

    public function test_guest_cannot_add_education(): void
    {
        $this->post(route('seeker.educations.store'), [])
            ->assertRedirect(route('login'));
    }

    public function test_employer_cannot_access_education_routes(): void
    {
        $employer = User::factory()->employer()->create();

        $this->actingAs($employer)
            ->get(route('seeker.educations.index'))
            ->assertForbidden();
    }
}
