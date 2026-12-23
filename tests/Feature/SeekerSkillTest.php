<?php

namespace Tests\Feature;

use App\Enums\SkillLevel;
use App\Enums\SkillType;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TF-10: Sebagai pencari kerja, saya ingin mencantumkan keahlian
 * agar perusahaan mengetahui kemampuan saya.
 *
 * Catatan implementasi:
 * - Tidak ada aturan duplikat nama skill pada SkillRequest maupun di database level.
 *   AC-03 (duplikat) didokumentasikan sebagai "belum diterapkan" – test duplikat
 *   ditulis sebagai dokumentasi perilaku aktual (duplikat diizinkan).
 */
class SeekerSkillTest extends TestCase
{
    use RefreshDatabase;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seeker = User::factory()->jobSeeker()->create();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-01: Penambahan lebih dari satu keahlian
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_add_a_skill_with_valid_data(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), [
                'name'  => 'Laravel',
                'type'  => SkillType::Hard->value,
                'level' => SkillLevel::Advanced->value,
            ]);

        $response->assertRedirect(route('seeker.skills.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('skills', [
            'user_id' => $this->seeker->id,
            'name'    => 'Laravel',
            'type'    => SkillType::Hard->value,
            'level'   => SkillLevel::Advanced->value,
        ]);
    }

    public function test_seeker_can_add_multiple_skills(): void
    {
        $skillsData = [
            ['name' => 'Laravel',      'type' => SkillType::Hard->value, 'level' => SkillLevel::Advanced->value],
            ['name' => 'Komunikasi',   'type' => SkillType::Soft->value, 'level' => SkillLevel::Intermediate->value],
            ['name' => 'SQL',          'type' => SkillType::Hard->value, 'level' => SkillLevel::Beginner->value],
        ];

        foreach ($skillsData as $data) {
            $this->actingAs($this->seeker)
                ->post(route('seeker.skills.store'), $data)
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(3, $this->seeker->skills()->count());

        foreach ($skillsData as $data) {
            $this->assertDatabaseHas('skills', array_merge(
                ['user_id' => $this->seeker->id],
                $data
            ));
        }
    }

    public function test_skill_is_associated_to_the_correct_user(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();

        $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), [
                'name'  => 'Figma',
                'type'  => SkillType::Hard->value,
                'level' => SkillLevel::Intermediate->value,
            ]);

        $this->assertDatabaseHas('skills', [
            'user_id' => $this->seeker->id,
            'name'    => 'Figma',
        ]);

        $this->assertDatabaseMissing('skills', [
            'user_id' => $otherSeeker->id,
            'name'    => 'Figma',
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-02: Pengubahan dan penghapusan keahlian
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_update_own_skill(): void
    {
        $skill = Skill::factory()->for($this->seeker)->create([
            'name'  => 'Skill Lama',
            'type'  => SkillType::Hard->value,
            'level' => SkillLevel::Beginner->value,
        ]);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.skills.update', $skill), [
                'name'  => 'Skill Diperbarui',
                'type'  => SkillType::Soft->value,
                'level' => SkillLevel::Expert->value,
            ]);

        $response->assertRedirect(route('seeker.skills.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('skills', [
            'id'    => $skill->id,
            'name'  => 'Skill Diperbarui',
            'type'  => SkillType::Soft->value,
            'level' => SkillLevel::Expert->value,
        ]);
    }

    public function test_seeker_can_delete_own_skill(): void
    {
        $skill = Skill::factory()->for($this->seeker)->create();

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.skills.destroy', $skill));

        $response->assertRedirect(route('seeker.skills.index'));

        $this->assertDatabaseMissing('skills', [
            'id' => $skill->id,
        ]);
    }

    public function test_seeker_cannot_update_another_users_skill(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        $skill       = Skill::factory()->for($otherSeeker)->create([
            'name'  => 'Skill Milik User Lain',
            'type'  => SkillType::Hard->value,
            'level' => SkillLevel::Intermediate->value,
        ]);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.skills.update', $skill), [
                'name'  => 'Skill Dicuri',
                'type'  => SkillType::Soft->value,
                'level' => SkillLevel::Expert->value,
            ]);

        $response->assertForbidden();

        $this->assertDatabaseHas('skills', [
            'id'   => $skill->id,
            'name' => 'Skill Milik User Lain',
        ]);
    }

    public function test_seeker_cannot_delete_another_users_skill(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        $skill       = Skill::factory()->for($otherSeeker)->create();

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.skills.destroy', $skill));

        $response->assertForbidden();

        $this->assertDatabaseHas('skills', [
            'id' => $skill->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // AC-03: Validasi nama keahlian kosong dan duplikat
    // ─────────────────────────────────────────────────────────────

    public function test_skill_add_fails_when_name_is_empty(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), [
                'name'  => '',
                'type'  => SkillType::Hard->value,
                'level' => SkillLevel::Beginner->value,
            ]);

        $response->assertSessionHasErrors(['name']);

        $this->assertSame(0, $this->seeker->skills()->count());
    }

    public function test_skill_add_fails_when_type_is_invalid(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), [
                'name'  => 'Laravel',
                'type'  => 'tipe_tidak_valid',
                'level' => SkillLevel::Beginner->value,
            ]);

        $response->assertSessionHasErrors(['type']);
    }

    public function test_skill_add_fails_when_level_is_invalid(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), [
                'name'  => 'Laravel',
                'type'  => SkillType::Hard->value,
                'level' => 'level_tidak_valid',
            ]);

        $response->assertSessionHasErrors(['level']);
    }

    public function test_skill_add_fails_when_name_exceeds_max_length(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), [
                'name'  => str_repeat('a', 101), // max 100 karakter
                'type'  => SkillType::Hard->value,
                'level' => SkillLevel::Beginner->value,
            ]);

        $response->assertSessionHasErrors(['name']);
    }

    /**
     * AC-03 (Duplikat) – DOKUMENTASI PERILAKU AKTUAL:
     * Tidak ada constraint unik pada kolom 'name' di tabel skills,
     * dan tidak ada validasi unique pada SkillRequest.
     * Oleh karena itu, nama skill yang sama dapat ditambahkan lebih dari sekali.
     * Ini adalah catatan gap antara Acceptance Criteria dan implementasi aktual.
     */
    public function test_skill_allows_duplicate_names_because_no_unique_constraint_is_implemented(): void
    {
        // Tambahkan skill dengan nama sama dua kali
        $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), [
                'name'  => 'Laravel',
                'type'  => SkillType::Hard->value,
                'level' => SkillLevel::Beginner->value,
            ]);

        $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), [
                'name'  => 'Laravel',
                'type'  => SkillType::Hard->value,
                'level' => SkillLevel::Advanced->value,
            ]);

        // Sistem mengizinkan duplikat (belum ada validasi duplikat)
        $this->assertSame(2, $this->seeker->skills()->where('name', 'Laravel')->count());
    }

    // ─────────────────────────────────────────────────────────────
    // AC-04: Tampilan daftar keahlian
    // ─────────────────────────────────────────────────────────────

    public function test_seeker_can_view_skills_list(): void
    {
        Skill::factory()->for($this->seeker)->create(['name' => 'Laravel']);
        Skill::factory()->for($this->seeker)->create(['name' => 'Komunikasi']);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.skills.index'));

        $response->assertOk()
            ->assertViewIs('seeker.skills.index')
            ->assertSee('Laravel')
            ->assertSee('Komunikasi');
    }

    public function test_skills_list_only_shows_current_users_skills(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        Skill::factory()->for($this->seeker)->create(['name' => 'Skill Saya']);
        Skill::factory()->for($otherSeeker)->create(['name' => 'Skill Orang Lain']);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.skills.index'));

        $response->assertOk()
            ->assertSee('Skill Saya')
            ->assertDontSee('Skill Orang Lain');
    }

    public function test_seeker_can_access_skill_edit_page(): void
    {
        $skill = Skill::factory()->for($this->seeker)->create();

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.skills.edit', $skill));

        $response->assertOk()
            ->assertViewIs('seeker.skills.edit')
            ->assertViewHas('skill', $skill);
    }

    public function test_seeker_cannot_access_edit_page_for_another_users_skill(): void
    {
        $otherSeeker = User::factory()->jobSeeker()->create();
        $skill       = Skill::factory()->for($otherSeeker)->create();

        $this->actingAs($this->seeker)
            ->get(route('seeker.skills.edit', $skill))
            ->assertForbidden();
    }

    // ─────────────────────────────────────────────────────────────
    // AC-05: Pesan keberhasilan
    // ─────────────────────────────────────────────────────────────

    public function test_add_skill_shows_success_message(): void
    {
        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), [
                'name'  => 'Laravel',
                'type'  => SkillType::Hard->value,
                'level' => SkillLevel::Advanced->value,
            ]);

        $response->assertSessionHas('success', 'Skill berhasil ditambahkan.');
    }

    public function test_update_skill_shows_success_message(): void
    {
        $skill = Skill::factory()->for($this->seeker)->create([
            'name'  => 'Skill Lama',
            'type'  => SkillType::Hard->value,
            'level' => SkillLevel::Beginner->value,
        ]);

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.skills.update', $skill), [
                'name'  => 'Skill Baru',
                'type'  => SkillType::Soft->value,
                'level' => SkillLevel::Intermediate->value,
            ]);

        $response->assertSessionHas('success', 'Skill berhasil diperbarui.');
    }

    public function test_delete_skill_shows_success_message(): void
    {
        $skill = Skill::factory()->for($this->seeker)->create();

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.skills.destroy', $skill));

        $response->assertSessionHas('success', 'Skill berhasil dihapus.');
    }

    // ─────────────────────────────────────────────────────────────
    // Autentikasi & Otorisasi
    // ─────────────────────────────────────────────────────────────

    public function test_guest_cannot_view_skills_list(): void
    {
        $this->get(route('seeker.skills.index'))
            ->assertRedirect(route('login'));
    }

    public function test_guest_cannot_add_skill(): void
    {
        $this->post(route('seeker.skills.store'), [])
            ->assertRedirect(route('login'));
    }

    public function test_employer_cannot_access_skills_routes(): void
    {
        $employer = User::factory()->employer()->create();

        $this->actingAs($employer)
            ->get(route('seeker.skills.index'))
            ->assertForbidden();
    }
}
