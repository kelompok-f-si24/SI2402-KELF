<?php

namespace Tests\Feature;

use App\Models\JobSeekerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * TF-8: Sebagai pencari kerja, saya ingin mengelola profil
 * agar perusahaan dapat mengetahui informasi diri saya.
 */
#[TestDox('TF-8: Pengelolaan Profil Pencari Kerja')]
class SeekerProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->seeker = User::factory()->jobSeeker()->create([
            'name'  => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '081234567890',
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-01: Pencari kerja mengisi informasi profil dengan data valid
    // ─────────────────────────────────────────────────────────────

    #[TestDox('AC-01: Pencari kerja dapat memperbarui profil dengan data valid')]
    public function test_seeker_can_update_profile_with_valid_data(): void
    {
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'          => 'Budi Santoso',
                'email'         => 'budi@example.com',
                'phone'         => '081234567890',
                'domicile'      => 'Jakarta',
                'summary'       => 'Saya seorang pengembang Laravel dengan pengalaman 3 tahun.',
                'portfolio_url' => 'https://budisantoso.dev',
            ]);

        $response->assertRedirect(route('seeker.profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id'    => $this->seeker->id,
            'name'  => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '081234567890',
        ]);

        $this->assertDatabaseHas('job_seeker_profiles', [
            'user_id'       => $this->seeker->id,
            'domicile'      => 'Jakarta',
            'portfolio_url' => 'https://budisantoso.dev',
        ]);
    }

    public function test_seeker_can_update_profile_with_photo(): void
    {
        // Menggunakan create() dengan mime type gambar agar tidak membutuhkan GD extension
        $photo = UploadedFile::fake()->create('profile.jpg', 100, 'image/jpeg');

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi Santoso',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
                'photo' => $photo,
            ]);

        $response->assertRedirect(route('seeker.profile.edit'))
            ->assertSessionHasNoErrors();

        $profile = $this->seeker->fresh()->profile;
        $this->assertNotNull($profile->photo);
        Storage::disk('public')->assertExists($profile->photo);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-02: Pencari kerja mengubah informasi profil yang sudah tersimpan
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_update_existing_profile_data(): void
    {
        // Buat profil awal
        JobSeekerProfile::factory()->for($this->seeker)->create([
            'domicile'      => 'Bandung',
            'summary'       => 'Deskripsi lama.',
            'portfolio_url' => 'https://lama.dev',
        ]);

        // Update dengan data baru
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'          => 'Budi Diperbarui',
                'email'         => 'budi@example.com',
                'phone'         => '081234567890',
                'domicile'      => 'Surabaya',
                'summary'       => 'Deskripsi baru yang sudah diperbarui.',
                'portfolio_url' => 'https://baru.dev',
            ]);

        $response->assertRedirect(route('seeker.profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id'   => $this->seeker->id,
            'name' => 'Budi Diperbarui',
        ]);

        $this->assertDatabaseHas('job_seeker_profiles', [
            'user_id'       => $this->seeker->id,
            'domicile'      => 'Surabaya',
            'summary'       => 'Deskripsi baru yang sudah diperbarui.',
            'portfolio_url' => 'https://baru.dev',
        ]);

        // Data lama seharusnya tidak ada lagi
        $this->assertDatabaseMissing('job_seeker_profiles', [
            'user_id'  => $this->seeker->id,
            'domicile' => 'Bandung',
        ]);
    }

    public function test_updating_photo_replaces_old_photo_in_storage(): void
    {
        // Simpan foto lama
        $oldPhotoPath = 'photos/old-photo.jpg';
        Storage::disk('public')->put($oldPhotoPath, 'fake old image');

        JobSeekerProfile::factory()->for($this->seeker)->create([
            'photo' => $oldPhotoPath,
        ]);

        // Upload foto baru – gunakan create() dengan mime type agar tidak butuh GD extension
        $newPhoto = UploadedFile::fake()->create('new-photo.jpg', 100, 'image/jpeg');

        $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi Santoso',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
                'photo' => $newPhoto,
            ]);

        // Foto lama harus dihapus
        Storage::disk('public')->assertMissing($oldPhotoPath);

        // Foto baru harus ada
        $newPhotoPath = $this->seeker->fresh()->profile->photo;
        $this->assertNotNull($newPhotoPath);
        Storage::disk('public')->assertExists($newPhotoPath);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-03: Validasi field wajib dan format data tidak valid
    // ─────────────────────────────────────────────────────────────

    public function test_profile_update_fails_when_name_is_empty(): void
    {
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => '',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
            ]);

        $response->assertSessionHasErrors(['name']);
    }

    public function test_profile_update_fails_when_email_is_empty(): void
    {
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi',
                'email' => '',
                'phone' => '081234567890',
            ]);

        $response->assertSessionHasErrors(['email']);
    }

    public function test_profile_update_fails_when_email_format_is_invalid(): void
    {
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi',
                'email' => 'bukan-email-valid',
                'phone' => '081234567890',
            ]);

        $response->assertSessionHasErrors(['email']);
    }

    public function test_profile_update_fails_when_email_is_already_used_by_another_user(): void
    {
        $otherUser = User::factory()->jobSeeker()->create(['email' => 'other@example.com']);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi',
                'email' => 'other@example.com',
                'phone' => '081234567890',
            ]);

        $response->assertSessionHasErrors(['email']);
    }

    public function test_profile_update_fails_when_phone_format_is_invalid(): void
    {
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi',
                'email' => 'budi@example.com',
                'phone' => '123456',  // Tidak diawali 08 atau +62
            ]);

        $response->assertSessionHasErrors(['phone']);
    }

    public function test_profile_update_fails_when_phone_is_empty(): void
    {
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi',
                'email' => 'budi@example.com',
                'phone' => '',
            ]);

        $response->assertSessionHasErrors(['phone']);
    }

    public function test_profile_update_fails_when_portfolio_url_format_is_invalid(): void
    {
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'          => 'Budi',
                'email'         => 'budi@example.com',
                'phone'         => '081234567890',
                'portfolio_url' => 'bukan-url-valid',
            ]);

        $response->assertSessionHasErrors(['portfolio_url']);
    }

    public function test_profile_update_fails_when_photo_is_not_an_image(): void
    {
        $fakeFile = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
                'photo' => $fakeFile,
            ]);

        $response->assertSessionHasErrors(['photo']);
    }

    public function test_profile_update_fails_when_photo_size_exceeds_limit(): void
    {
        // Foto melebihi 2048 KB (2 MB)
        // Menggunakan create() karena GD extension tidak tersedia di environment ini
        $largePhoto = UploadedFile::fake()->create('large.jpg', 3000, 'image/jpeg');

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
                'photo' => $largePhoto,
            ]);

        $response->assertSessionHasErrors(['photo']);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-04: Tampilan informasi profil
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_view_profile_edit_page(): void
    {
        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.profile.edit'));

        $response->assertOk()
            ->assertViewIs('seeker.profile')
            ->assertViewHas('user', $this->seeker)
            ->assertViewHas('profile');
    }

    public function test_profile_page_creates_profile_if_not_exists(): void
    {
        // Pastikan belum ada profil
        $this->assertDatabaseMissing('job_seeker_profiles', [
            'user_id' => $this->seeker->id,
        ]);

        $this->actingAs($this->seeker)
            ->get(route('seeker.profile.edit'))
            ->assertOk();

        // Profile seharusnya otomatis dibuat
        $this->assertDatabaseHas('job_seeker_profiles', [
            'user_id' => $this->seeker->id,
        ]);
    }

    public function test_profile_page_shows_existing_profile_data(): void
    {
        JobSeekerProfile::factory()->for($this->seeker)->create([
            'domicile' => 'Yogyakarta',
            'summary'  => 'Ringkasan profil saya.',
        ]);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.profile.edit'));

        $response->assertOk()
            ->assertSee('Yogyakarta')
            ->assertSee('Ringkasan profil saya.');
    }

    // ─────────────────────────────────────────────────────────────
    // AC-05: Pesan keberhasilan setelah profil diperbarui
    // ─────────────────────────────────────────────────────────────

    public function test_profile_update_shows_success_message(): void
    {
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi Santoso',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
            ]);

        $response->assertSessionHas('success', 'Profil berhasil diperbarui.');
    }

    public function test_delete_photo_shows_success_message(): void
    {
        $photoPath = 'photos/test-photo.jpg';
        Storage::disk('public')->put($photoPath, 'fake image content');

        JobSeekerProfile::factory()->for($this->seeker)->create([
            'photo' => $photoPath,
        ]);

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.profile.photo.destroy'));

        $response->assertRedirect(route('seeker.profile.edit'))
            ->assertSessionHas('success', 'Foto profil berhasil dihapus.');

        // Foto harus dihapus dari storage
        Storage::disk('public')->assertMissing($photoPath);

        // Field photo di database harus null
        $this->assertDatabaseHas('job_seeker_profiles', [
            'user_id' => $this->seeker->id,
            'photo'   => null,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // Autentikasi & Otorisasi
    // ─────────────────────────────────────────────────────────────

    public function test_guest_cannot_access_profile_page(): void
    {
        $this->get(route('seeker.profile.edit'))
            ->assertRedirect(route('login'));
    }

    public function test_guest_cannot_update_profile(): void
    {
        $this->put(route('seeker.profile.update'), [])
            ->assertRedirect(route('login'));
    }

    public function test_employer_cannot_access_seeker_profile_page(): void
    {
        $employer = User::factory()->employer()->create();

        $this->actingAs($employer)
            ->get(route('seeker.profile.edit'))
            ->assertForbidden();
    }

    public function test_employer_cannot_update_seeker_profile(): void
    {
        $employer = User::factory()->employer()->create();

        $this->actingAs($employer)
            ->put(route('seeker.profile.update'), [])
            ->assertForbidden();
    }

    public function test_profile_update_allows_same_email_for_current_user(): void
    {
        // Seeker mengupdate dengan email miliknya sendiri (tidak boleh error unique)
        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.profile.update'), [
                'name'  => 'Budi Santoso',
                'email' => 'budi@example.com',  // email milik sendiri
                'phone' => '081234567890',
            ]);

        $response->assertSessionHasNoErrors();
    }
}
