<?php

namespace Tests\Feature\WhiteBoxTesting;

use App\Models\JobSeekerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * White Box Testing: TF-8 Pengelolaan Profil Pencari Kerja
 *
 * Menguji:
 * - Controller: App\Http\Controllers\Seeker\ProfileController
 * - FormRequest: App\Http\Requests\Seeker\ProfileUpdateRequest
 * - Model: App\Models\User, App\Models\JobSeekerProfile
 * - Route: seeker.profile.edit, seeker.profile.update (prefix /seeker/profil)
 */
#[TestDox('TF-8: White Box Testing - Pengelolaan Profil Pencari Kerja')]
class SeekerProfileWhiteBoxTest extends TestCase
{
    use RefreshDatabase;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seeker = User::factory()->jobSeeker()->create([
            'name'  => 'User Awal',
            'email' => 'seeker@example.com',
            'phone' => '081234567890',
        ]);
    }

    /**
     * TC-TF8-01 — Menampilkan halaman profil
     */
    #[TestDox('TC-TF8-01: Menampilkan halaman profil pencari kerja yang telah login')]
    public function test_tc_tf8_01_menampilkan_halaman_profil(): void
    {
        JobSeekerProfile::factory()->for($this->seeker)->create([
            'domicile' => 'Bandung',
            'summary'  => 'Fresh graduate Sistem Informasi',
        ]);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.profile.edit'));

        $response->assertOk()
            ->assertViewIs('seeker.profile')
            ->assertViewHas('user', $this->seeker)
            ->assertViewHas('profile')
            ->assertSee('Bandung')
            ->assertSee('Fresh graduate Sistem Informasi');
    }

    /**
     * TC-TF8-02 — Memperbarui informasi profil
     */
    #[TestDox('TC-TF8-02: Memperbarui informasi profil dengan data valid')]
    public function test_tc_tf8_02_memperbarui_informasi_profil(): void
    {
        $payload = [
            'name'          => 'Budi Santoso',
            'email'         => 'seeker@example.com',
            'phone'         => '081234567890',
            'domicile'      => 'Bandung',
            'summary'       => 'Fresh graduate Sistem Informasi',
            'portfolio_url' => 'https://budisantoso.dev',
        ];

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), $payload);

        $response->assertRedirect(route('seeker.profile.edit'))
            ->assertSessionHas('success', 'Profil berhasil diperbarui.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id'    => $this->seeker->id,
            'name'  => 'Budi Santoso',
            'phone' => '081234567890',
        ]);

        $this->assertDatabaseHas('job_seeker_profiles', [
            'user_id'  => $this->seeker->id,
            'domicile' => 'Bandung',
            'summary'  => 'Fresh graduate Sistem Informasi',
        ]);
    }

    /**
     * TC-TF8-03 — Memperbarui profil dengan field wajib kosong
     */
    #[TestDox('TC-TF8-03: Menolak pembaruan profil apabila nama (field wajib) kosong')]
    public function test_tc_tf8_03_memperbarui_profil_dengan_field_wajib_kosong(): void
    {
        $payload = [
            'name'     => '', // Kosong
            'email'    => 'seeker@example.com',
            'phone'    => '081234567890',
            'domicile' => 'Bandung',
        ];

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), $payload);

        $response->assertSessionHasErrors(['name']);

        $this->assertDatabaseHas('users', [
            'id'   => $this->seeker->id,
            'name' => 'User Awal',
        ]);
    }

    /**
     * TC-TF8-04 — Memperbarui profil dengan format nomor telepon tidak valid
     */
    #[TestDox('TC-TF8-04: Menolak pembaruan profil apabila format nomor telepon tidak valid')]
    public function test_tc_tf8_04_memperbarui_profil_dengan_format_nomor_telepon_tidak_valid(): void
    {
        $payload = [
            'name'  => 'Budi Santoso',
            'email' => 'seeker@example.com',
            'phone' => 'abc123xyz', // Invalid
        ];

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), $payload);

        $response->assertSessionHasErrors(['phone']);

        $this->assertDatabaseMissing('users', [
            'id'    => $this->seeker->id,
            'phone' => 'abc123xyz',
        ]);
    }
}
