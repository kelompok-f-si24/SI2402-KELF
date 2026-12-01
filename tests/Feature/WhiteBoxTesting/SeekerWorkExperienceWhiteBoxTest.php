<?php

namespace Tests\Feature\WhiteBoxTesting;

use App\Enums\EmploymentType;
use App\Models\User;
use App\Models\WorkExperience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * White Box Testing: TF-11 Pengelolaan Pengalaman Kerja
 *
 * Menguji:
 * - Controller: App\Http\Controllers\Seeker\WorkExperienceController
 * - FormRequest: App\Http\Requests\Seeker\WorkExperienceRequest
 * - Model: App\Models\WorkExperience
 * - Trait: App\Http\Controllers\Seeker\Concerns\EnsuresOwnership
 * - Route: seeker.experiences.* (prefix /seeker/pengalaman)
 */
#[TestDox('TF-11: White Box Testing - Pengelolaan Pengalaman Kerja')]
class SeekerWorkExperienceWhiteBoxTest extends TestCase
{
    use RefreshDatabase;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seeker = User::factory()->jobSeeker()->create([
            'name'  => 'Pencari Kerja Exp',
            'email' => 'exp@example.com',
        ]);
    }

    /**
     * TC-TF11-01 — Menampilkan daftar pengalaman kerja
     */
    #[TestDox('TC-TF11-01: Menampilkan daftar riwayat pengalaman kerja milik pencari kerja')]
    public function test_tc_tf11_01_menampilkan_daftar_pengalaman_kerja(): void
    {
        WorkExperience::factory()->for($this->seeker)->create([
            'company_name'    => 'PT Inovasi Solusi Nusantara',
            'position'        => 'Backend Developer',
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2023-01-01',
            'end_date'        => '2024-01-01',
        ]);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.experiences.index'));

        $response->assertOk()
            ->assertViewIs('seeker.experiences.index')
            ->assertViewHas('experiences')
            ->assertViewHas('employmentTypes')
            ->assertSee('PT Inovasi Solusi Nusantara')
            ->assertSee('Backend Developer');

        $this->assertSame(1, $this->seeker->workExperiences()->count());
    }

    /**
     * TC-TF11-02 — Menambahkan pengalaman kerja valid
     */
    #[TestDox('TC-TF11-02: Menambahkan pengalaman kerja dengan data lengkap dan valid')]
    public function test_tc_tf11_02_menambahkan_pengalaman_kerja_valid(): void
    {
        $payload = [
            'company_name'    => 'PT Teknologi Indonesia',
            'position'        => 'Web Developer',
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2024-01-01',
            'end_date'        => '2025-01-01',
            'description'     => 'Mengembangkan aplikasi web',
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), $payload);

        $response->assertRedirect(route('seeker.experiences.index'))
            ->assertSessionHas('success', 'Pengalaman kerja berhasil ditambahkan.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('work_experiences', [
            'user_id'         => $this->seeker->id,
            'company_name'    => 'PT Teknologi Indonesia',
            'position'        => 'Web Developer',
            'employment_type' => EmploymentType::FullTime->value,
            'description'     => 'Mengembangkan aplikasi web',
        ]);

        $experience = WorkExperience::where('user_id', $this->seeker->id)->first();
        $this->assertNotNull($experience);
        $this->assertSame('2024-01-01', $experience->start_date->format('Y-m-d'));
        $this->assertSame('2025-01-01', $experience->end_date->format('Y-m-d'));
    }

    /**
     * TC-TF11-03 — Menambahkan pengalaman kerja dengan nama perusahaan kosong
     */
    #[TestDox('TC-TF11-03: Menolak penambahan pengalaman kerja apabila nama perusahaan kosong')]
    public function test_tc_tf11_03_menambahkan_pengalaman_kerja_dengan_nama_perusahaan_kosong(): void
    {
        $payload = [
            'company_name'    => '', // Kosong
            'position'        => 'Web Developer',
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2024-01-01',
            'end_date'        => '2025-01-01',
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), $payload);

        $response->assertSessionHasErrors(['company_name']);

        $this->assertDatabaseMissing('work_experiences', [
            'user_id'  => $this->seeker->id,
            'position' => 'Web Developer',
        ]);
    }

    /**
     * TC-TF11-04 — Menambahkan pengalaman kerja dengan posisi kosong
     */
    #[TestDox('TC-TF11-04: Menolak penambahan pengalaman kerja apabila posisi jabatan kosong')]
    public function test_tc_tf11_04_menambahkan_pengalaman_kerja_dengan_posisi_kosong(): void
    {
        $payload = [
            'company_name'    => 'PT Teknologi Indonesia',
            'position'        => '', // Kosong
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2024-01-01',
            'end_date'        => '2025-01-01',
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), $payload);

        $response->assertSessionHasErrors(['position']);

        $this->assertDatabaseMissing('work_experiences', [
            'user_id'      => $this->seeker->id,
            'company_name' => 'PT Teknologi Indonesia',
        ]);
    }

    /**
     * TC-TF11-05 — Menambahkan pengalaman kerja dengan tanggal tidak valid
     */
    #[TestDox('TC-TF11-05: Menolak penambahan jika tanggal selesai lebih awal dari tanggal mulai')]
    public function test_tc_tf11_05_menambahkan_pengalaman_kerja_dengan_tanggal_tidak_valid(): void
    {
        $payload = [
            'company_name'    => 'PT Teknologi Indonesia',
            'position'        => 'Web Developer',
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2024-01-01',
            'end_date'        => '2023-01-01', // Lebih awal dari start_date
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), $payload);

        $response->assertSessionHasErrors(['end_date']);

        $this->assertDatabaseMissing('work_experiences', [
            'user_id'      => $this->seeker->id,
            'company_name' => 'PT Teknologi Indonesia',
        ]);
    }

    /**
     * TC-TF11-06 — Menambahkan pengalaman kerja yang masih berlangsung
     */
    #[TestDox('TC-TF11-06: Menyimpan pengalaman kerja yang masih berlangsung (end_date kosong)')]
    public function test_tc_tf11_06_menambahkan_pengalaman_kerja_yang_masih_berlangsung(): void
    {
        $payload = [
            'company_name'    => 'PT Teknologi Indonesia Aktif',
            'position'        => 'Web Developer',
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2024-01-01',
            'end_date'        => null,
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.experiences.store'), $payload);

        $response->assertRedirect(route('seeker.experiences.index'))
            ->assertSessionHas('success', 'Pengalaman kerja berhasil ditambahkan.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('work_experiences', [
            'user_id'      => $this->seeker->id,
            'company_name' => 'PT Teknologi Indonesia Aktif',
            'end_date'     => null,
        ]);

        $experience = WorkExperience::where('user_id', $this->seeker->id)
            ->where('company_name', 'PT Teknologi Indonesia Aktif')
            ->first();

        $this->assertNotNull($experience);
        $this->assertStringContainsString('Sekarang', $experience->period());
    }

    /**
     * TC-TF11-07 — Mengubah pengalaman kerja
     */
    #[TestDox('TC-TF11-07: Mengubah informasi posisi jabatan pada pengalaman kerja')]
    public function test_tc_tf11_07_mengubah_pengalaman_kerja(): void
    {
        $experience = WorkExperience::factory()->for($this->seeker)->create([
            'company_name'    => 'PT Teknologi Indonesia',
            'position'        => 'Web Developer',
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2024-01-01',
            'end_date'        => '2025-01-01',
        ]);

        $updatePayload = [
            'company_name'    => 'PT Teknologi Indonesia',
            'position'        => 'Software Developer', // Diubah menjadi Software Developer
            'employment_type' => EmploymentType::FullTime->value,
            'start_date'      => '2024-01-01',
            'end_date'        => '2025-01-01',
        ];

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.experiences.update', $experience), $updatePayload);

        $response->assertRedirect(route('seeker.experiences.index'))
            ->assertSessionHas('success', 'Pengalaman kerja berhasil diperbarui.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('work_experiences', [
            'id'       => $experience->id,
            'position' => 'Software Developer',
        ]);

        $this->assertDatabaseMissing('work_experiences', [
            'id'       => $experience->id,
            'position' => 'Web Developer',
        ]);
    }

    /**
     * TC-TF11-08 — Menghapus pengalaman kerja
     */
    #[TestDox('TC-TF11-08: Menghapus data pengalaman kerja dari database')]
    public function test_tc_tf11_08_menghapus_pengalaman_kerja(): void
    {
        $experience = WorkExperience::factory()->for($this->seeker)->create([
            'company_name' => 'PT Hapus Eksperimen',
        ]);

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.experiences.destroy', $experience));

        $response->assertRedirect(route('seeker.experiences.index'))
            ->assertSessionHas('success', 'Pengalaman kerja berhasil dihapus.');

        $this->assertDatabaseMissing('work_experiences', [
            'id' => $experience->id,
        ]);
    }
}
