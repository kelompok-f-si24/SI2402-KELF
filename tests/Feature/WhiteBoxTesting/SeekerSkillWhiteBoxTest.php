<?php

namespace Tests\Feature\WhiteBoxTesting;

use App\Enums\SkillLevel;
use App\Enums\SkillType;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * White Box Testing: TF-10 Pengelolaan Skills
 *
 * Menguji:
 * - Controller: App\Http\Controllers\Seeker\SkillController
 * - FormRequest: App\Http\Requests\Seeker\SkillRequest
 * - Model: App\Models\Skill
 * - Trait: App\Http\Controllers\Seeker\Concerns\EnsuresOwnership
 * - Route: seeker.skills.* (prefix /seeker/skill)
 */
#[TestDox('TF-10: White Box Testing - Pengelolaan Skills')]
class SeekerSkillWhiteBoxTest extends TestCase
{
    use RefreshDatabase;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seeker = User::factory()->jobSeeker()->create([
            'name'  => 'Pencari Kerja Skill',
            'email' => 'skill@example.com',
        ]);
    }

    /**
     * TC-TF10-01 — Menampilkan daftar skills
     */
    #[TestDox('TC-TF10-01: Menampilkan daftar keahlian (hard skill dan soft skill) milik pencari kerja')]
    public function test_tc_tf10_01_menampilkan_daftar_skills(): void
    {
        Skill::factory()->for($this->seeker)->create([
            'name'  => 'Laravel Framework',
            'type'  => SkillType::Hard->value,
            'level' => SkillLevel::Advanced->value,
        ]);

        Skill::factory()->for($this->seeker)->create([
            'name'  => 'Public Speaking',
            'type'  => SkillType::Soft->value,
            'level' => SkillLevel::Intermediate->value,
        ]);

        $response = $this->actingAs($this->seeker)
            ->get(route('seeker.skills.index'));

        $response->assertOk()
            ->assertViewIs('seeker.skills.index')
            ->assertViewHas('skillsByType')
            ->assertViewHas('types')
            ->assertViewHas('levels')
            ->assertSee('Laravel Framework')
            ->assertSee('Public Speaking');

        $this->assertCount(2, $this->seeker->skills);
    }

    /**
     * TC-TF10-02 — Menambahkan hard skill
     */
    #[TestDox('TC-TF10-02: Menambahkan keahlian teknis (Hard Skill) dengan data valid')]
    public function test_tc_tf10_02_menambahkan_hard_skill(): void
    {
        $payload = [
            'name'  => 'Laravel',
            'type'  => SkillType::Hard->value,
            'level' => SkillLevel::Advanced->value,
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), $payload);

        $response->assertRedirect(route('seeker.skills.index'))
            ->assertSessionHas('success', 'Skill berhasil ditambahkan.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('skills', [
            'user_id' => $this->seeker->id,
            'name'    => 'Laravel',
            'type'    => SkillType::Hard->value,
            'level'   => SkillLevel::Advanced->value,
        ]);
    }

    /**
     * TC-TF10-03 — Menambahkan soft skill
     */
    #[TestDox('TC-TF10-03: Menambahkan keahlian interpersonal (Soft Skill) dengan data valid')]
    public function test_tc_tf10_03_menambahkan_soft_skill(): void
    {
        $payload = [
            'name'  => 'Communication',
            'type'  => SkillType::Soft->value,
            'level' => SkillLevel::Intermediate->value,
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), $payload);

        $response->assertRedirect(route('seeker.skills.index'))
            ->assertSessionHas('success', 'Skill berhasil ditambahkan.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('skills', [
            'user_id' => $this->seeker->id,
            'name'    => 'Communication',
            'type'    => SkillType::Soft->value,
            'level'   => SkillLevel::Intermediate->value,
        ]);
    }

    /**
     * TC-TF10-04 — Menambahkan skill dengan nama kosong
     */
    #[TestDox('TC-TF10-04: Menolak penambahan keahlian apabila nama skill kosong')]
    public function test_tc_tf10_04_menambahkan_skill_dengan_nama_kosong(): void
    {
        $payload = [
            'name'  => '', // Kosong
            'type'  => SkillType::Hard->value,
            'level' => SkillLevel::Beginner->value,
        ];

        $response = $this->actingAs($this->seeker)
            ->post(route('seeker.skills.store'), $payload);

        $response->assertSessionHasErrors(['name']);

        $this->assertDatabaseMissing('skills', [
            'user_id' => $this->seeker->id,
            'type'    => SkillType::Hard->value,
        ]);
    }

    /**
     * TC-TF10-05 — Mengubah informasi skill
     */
    #[TestDox('TC-TF10-05: Mengubah level penguasaan skill yang sudah tersimpan')]
    public function test_tc_tf10_05_mengubah_informasi_skill(): void
    {
        $skill = Skill::factory()->for($this->seeker)->create([
            'name'  => 'Laravel',
            'type'  => SkillType::Hard->value,
            'level' => SkillLevel::Intermediate->value,
        ]);

        $updatePayload = [
            'name'  => 'Laravel',
            'type'  => SkillType::Hard->value,
            'level' => SkillLevel::Advanced->value,
        ];

        $response = $this->actingAs($this->seeker)
            ->put(route('seeker.skills.update', $skill), $updatePayload);

        $response->assertRedirect(route('seeker.skills.index'))
            ->assertSessionHas('success', 'Skill berhasil diperbarui.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('skills', [
            'id'    => $skill->id,
            'name'  => 'Laravel',
            'level' => SkillLevel::Advanced->value,
        ]);

        $this->assertDatabaseMissing('skills', [
            'id'    => $skill->id,
            'level' => SkillLevel::Intermediate->value,
        ]);
    }

    /**
     * TC-TF10-06 — Menghapus skill
     */
    #[TestDox('TC-TF10-06: Menghapus keahlian yang dimiliki pencari kerja')]
    public function test_tc_tf10_06_menghapus_skill(): void
    {
        $skill = Skill::factory()->for($this->seeker)->create([
            'name' => 'Figma',
        ]);

        $response = $this->actingAs($this->seeker)
            ->delete(route('seeker.skills.destroy', $skill));

        $response->assertRedirect(route('seeker.skills.index'))
            ->assertSessionHas('success', 'Skill berhasil dihapus.');

        $this->assertDatabaseMissing('skills', [
            'id' => $skill->id,
        ]);
    }
}
