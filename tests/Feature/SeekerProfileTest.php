<?php

namespace Tests\Feature;

use App\Models\Education;
use App\Models\Skill;
use App\Models\User;
use App\Models\WorkExperience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeekerProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seeker = User::factory()->jobSeeker()->create();
    }

    public function test_seeker_pages_render(): void
    {
        $this->actingAs($this->seeker);

        foreach (['seeker.dashboard', 'seeker.profile.edit', 'seeker.educations.index', 'seeker.skills.index',
            'seeker.experiences.index', 'seeker.cv.show', 'seeker.jobs.index', 'seeker.applications.index',
            'seeker.applications.status'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_seeker_can_update_profile_with_photo(): void
    {
        Storage::fake('public');

        $this->actingAs($this->seeker)->put(route('seeker.profile.update'), [
            'name' => 'Nama Baru',
            'email' => 'baru@example.com',
            'phone' => '081298765432',
            'domicile' => 'Bandung',
            'summary' => 'Saya pengembang web.',
            'portfolio_url' => 'https://portofolio.test',
            'photo' => UploadedFile::fake()->create('foto.jpg', 200, 'image/jpeg'),
        ])->assertRedirect(route('seeker.profile.edit'))->assertSessionHas('success');

        $this->seeker->refresh();
        $this->assertSame('Nama Baru', $this->seeker->name);
        $this->assertSame('Bandung', $this->seeker->profile->domicile);
        Storage::disk('public')->assertExists($this->seeker->profile->photo);
    }

    public function test_profile_photo_must_be_an_image(): void
    {
        $this->actingAs($this->seeker)->put(route('seeker.profile.update'), [
            'name' => 'Nama',
            'email' => $this->seeker->email,
            'phone' => '081298765432',
            'photo' => UploadedFile::fake()->create('virus.exe', 10),
        ])->assertSessionHasErrors('photo');
    }

    public function test_seeker_can_manage_education(): void
    {
        $this->actingAs($this->seeker);

        $this->post(route('seeker.educations.store'), [
            'institution' => 'Telkom University', 'level' => 's1', 'major' => 'Sistem Informasi', 'start_year' => 2022, 'end_year' => 2026,
        ])->assertSessionHas('success');

        $education = $this->seeker->educations()->first();
        $this->assertSame('Telkom University', $education->institution);

        $this->get(route('seeker.educations.edit', $education))->assertOk();
        $this->put(route('seeker.educations.update', $education), [
            'institution' => 'Telkom University', 'level' => 's2', 'start_year' => 2022,
        ])->assertSessionHas('success');
        $this->assertSame('s2', $education->fresh()->level->value);

        $this->delete(route('seeker.educations.destroy', $education))->assertSessionHas('success');
        $this->assertModelMissing($education);
    }

    public function test_education_end_year_cannot_be_before_start_year(): void
    {
        $this->actingAs($this->seeker)->post(route('seeker.educations.store'), [
            'institution' => 'Kampus', 'level' => 's1', 'start_year' => 2022, 'end_year' => 2020,
        ])->assertSessionHasErrors('end_year');
    }

    public function test_seeker_can_manage_skills(): void
    {
        $this->actingAs($this->seeker);

        $this->post(route('seeker.skills.store'), ['name' => 'Laravel', 'type' => 'hard', 'level' => 'advanced'])->assertSessionHas('success');
        $skill = $this->seeker->skills()->first();

        $this->put(route('seeker.skills.update', $skill), ['name' => 'Laravel', 'type' => 'hard', 'level' => 'expert'])->assertSessionHas('success');
        $this->assertSame('expert', $skill->fresh()->level->value);

        $this->delete(route('seeker.skills.destroy', $skill))->assertSessionHas('success');
        $this->assertModelMissing($skill);
    }

    public function test_seeker_can_manage_work_experience(): void
    {
        $this->actingAs($this->seeker);

        $this->post(route('seeker.experiences.store'), [
            'company_name' => 'PT Contoh', 'position' => 'Intern', 'employment_type' => 'internship',
            'start_date' => '2024-01-01', 'end_date' => '2024-06-30', 'description' => 'Membuat API.',
        ])->assertSessionHas('success');

        $experience = $this->seeker->workExperiences()->first();
        $this->put(route('seeker.experiences.update', $experience), [
            'company_name' => 'PT Contoh', 'position' => 'Junior Developer', 'employment_type' => 'full_time', 'start_date' => '2024-01-01',
        ])->assertSessionHas('success');
        $this->assertSame('Junior Developer', $experience->fresh()->position);

        $this->delete(route('seeker.experiences.destroy', $experience))->assertSessionHas('success');
        $this->assertModelMissing($experience);
    }

    public function test_seeker_cannot_modify_another_users_records(): void
    {
        $other = User::factory()->jobSeeker()->create();
        $education = Education::factory()->for($other)->create();
        $skill = Skill::factory()->for($other)->create();
        $experience = WorkExperience::factory()->for($other)->create();

        $this->actingAs($this->seeker);

        $this->get(route('seeker.educations.edit', $education))->assertForbidden();
        $this->delete(route('seeker.skills.destroy', $skill))->assertForbidden();
        $this->delete(route('seeker.experiences.destroy', $experience))->assertForbidden();
        $this->assertModelExists($skill);
    }

    public function test_seeker_can_upload_replace_and_delete_cv(): void
    {
        Storage::fake('local');
        $this->actingAs($this->seeker);

        $this->post(route('seeker.cv.store'), ['cv' => UploadedFile::fake()->create('cv-lama.pdf', 300, 'application/pdf')])
            ->assertSessionHas('success', 'CV berhasil diunggah.');
        $oldPath = $this->seeker->fresh()->cv->file_path;

        $this->post(route('seeker.cv.store'), ['cv' => UploadedFile::fake()->create('cv-baru.pdf', 300, 'application/pdf')])
            ->assertSessionHas('success', 'CV berhasil diganti.');
        $cv = $this->seeker->fresh()->cv;
        $this->assertSame('cv-baru.pdf', $cv->original_name);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($cv->file_path);

        $this->get(route('seeker.cv.download'))->assertOk();

        $this->delete(route('seeker.cv.destroy'))->assertSessionHas('success');
        $this->assertNull($this->seeker->fresh()->cv);
        Storage::disk('local')->assertMissing($cv->file_path);
    }

    public function test_cv_upload_validates_format_and_size(): void
    {
        $this->actingAs($this->seeker);

        $this->post(route('seeker.cv.store'), ['cv' => UploadedFile::fake()->create('foto.png', 100, 'image/png')])->assertSessionHasErrors('cv');
        $this->post(route('seeker.cv.store'), ['cv' => UploadedFile::fake()->create('besar.pdf', 3000, 'application/pdf')])->assertSessionHasErrors('cv');
        $this->assertNull($this->seeker->fresh()->cv);
    }
}
