<?php

namespace Tests\Feature\WhiteBoxTesting;

use App\Enums\EducationLevel;
use App\Models\Education;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * White Box Testing: TF-9 Pengelolaan Pendidikan
 *
 * Menguji:
 * - Controller: App\Http\Controllers\Seeker\EducationController
 * - FormRequest: App\Http\Requests\Seeker\EducationRequest
 * - Model: App\Models\Education
 * - Trait: App\Http\Controllers\Seeker\Concerns\EnsuresOwnership
 * - Route: seeker.educations.* (prefix /seeker/pendidikan)
 */
#[TestDox('TF-9: White Box Testing - Pengelolaan Pendidikan')]
class SeekerEducationWhiteBoxTest extends TestCase
{
    use RefreshDatabase;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seeker = User::factory()->jobSeeker()->create([
            'name'  => 'Pencari Kerja Edu',
            'email' => 'edu@example.com',
        ]);
    }

    /**
     * TC-TF9-01 — Menampilkan daftar pendidikan
     */
    #[TestDox('TC-TF9-01: Menampilkan daftar riwayat pendidikan milik pencari kerja')]
    public function test_tc_tf9_01_menampilkan_daftar_pendidikan(): void
    {
        Education::factory()->for($this->seeker)->create([
            'institution' => 'Telkom University',
            'level'       => EducationLevel::S1->value,
            'major'       => 'Sistem Informasi',
            'start_year'  => 2020,
            'end_year'    => 2024,
        ]);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.educations.index'));

        $response->assertOk()
            ->assertViewIs('seeker.educations.index')
            ->assertViewHas('educations')
            ->assertViewHas('levels')
            ->assertSee('Telkom University')
            ->assertSee('Sistem Informasi');

        $this->assertSame(1, $this->seeker->educations()->count());
    }

    /**
     * TC-TF9-02 — Menambahkan pendidikan dengan data valid
     */
    #[TestDox('TC-TF9-02: Menambahkan riwayat pendidikan dengan data valid')]
    public function test_tc_tf9_02_menambahkan_pendidikan_dengan_data_valid(): void
    {
        $payload = [
            'institution' => 'Telkom University',
            'level'       => EducationLevel::S1->value,
            'major'       => 'Sistem Informasi',
            'start_year'  => 2024,
            'end_year'    => 2028,
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), $payload);

        $response->assertRedirect(route('seeker.educations.index'))
            ->assertSessionHas('success', 'Riwayat pendidikan berhasil ditambahkan.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('educations', [
            'user_id'     => $this->seeker->id,
            'institution' => 'Telkom University',
            'level'       => EducationLevel::S1->value,
            'major'       => 'Sistem Informasi',
            'start_year'  => 2024,
            'end_year'    => 2028,
        ]);
    }

    /**
     * TC-TF9-03 — Menambahkan pendidikan dengan field wajib kosong
     */
    #[TestDox('TC-TF9-03: Menolak penambahan pendidikan jika institusi (field wajib) kosong')]
    public function test_tc_tf9_03_menambahkan_pendidikan_dengan_field_wajib_kosong(): void
    {
        $payload = [
            'institution' => '', // Kosong
            'level'       => EducationLevel::S1->value,
            'major'       => 'Sistem Informasi',
            'start_year'  => 2024,
            'end_year'    => 2028,
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.educations.store'), $payload);

        $response->assertSessionHasErrors(['institution']);

        $this->assertDatabaseMissing('educations', [
            'user_id' => $this->seeker->id,
            'major'   => 'Sistem Informasi',
        ]);
    }

    /**
     * TC-TF9-04 — Mengubah informasi pendidikan
     */
    #[TestDox('TC-TF9-04: Mengubah informasi riwayat pendidikan yang sudah tersimpan')]
    public function test_tc_tf9_04_mengubah_informasi_pendidikan(): void
    {
        $education = Education::factory()->for($this->seeker)->create([
            'institution' => 'Telkom University',
            'level'       => EducationLevel::S1->value,
            'major'       => 'Sistem Informasi',
            'start_year'  => 2024,
            'end_year'    => 2028,
        ]);

        $updatePayload = [
            'institution' => 'Telkom University',
            'level'       => EducationLevel::S1->value,
            'major'       => 'Informatika', // Diubah menjadi Informatika
            'start_year'  => 2024,
            'end_year'    => 2028,
        ];

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.educations.update', $education), $updatePayload);

        $response->assertRedirect(route('seeker.educations.index'))
            ->assertSessionHas('success', 'Riwayat pendidikan berhasil diperbarui.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('educations', [
            'id'    => $education->id,
            'major' => 'Informatika',
        ]);

        $this->assertDatabaseMissing('educations', [
            'id'    => $education->id,
            'major' => 'Sistem Informasi',
        ]);
    }

    /**
     * TC-TF9-05 — Menghapus informasi pendidikan
     */
    #[TestDox('TC-TF9-05: Menghapus data riwayat pendidikan')]
    public function test_tc_tf9_05_menghapus_informasi_pendidikan(): void
    {
        $education = Education::factory()->for($this->seeker)->create([
            'institution' => 'Universitas Indonesia',
            'level'       => EducationLevel::S1->value,
        ]);

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.educations.destroy', $education));

        $response->assertRedirect(route('seeker.educations.index'))
            ->assertSessionHas('success', 'Riwayat pendidikan berhasil dihapus.');

        $this->assertDatabaseMissing('educations', [
            'id' => $education->id,
        ]);
    }
}
