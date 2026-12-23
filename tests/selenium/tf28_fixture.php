<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;

/**
 * Fixture TF-28 untuk test Selenium.
 *
 * Mode:
 *   php tf28_fixture.php setup   -> buat employer khusus + perusahaan + lowongan + 1 lamaran (status pending)
 *                                   lalu cetak JSON {job_id, job_title, application_id, employer_email,
 *                                   seeker_email, seeker_name}. Data lama dengan email yang sama dihapus dulu.
 *   php tf28_fixture.php cleanup -> hapus employer fixture (cascade: perusahaan, lowongan, lamaran).
 *
 * Akun demo seeker@lokerin.test tidak diubah selain diberi 1 lamaran sementara.
 */

require __DIR__ . '/../../vendor/autoload.php';

$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$mode = $argv[1] ?? 'setup';
$employerEmail = 'tf28.employer@lokerin.test';

if ($mode === 'cleanup') {
    User::where('email', $employerEmail)->get()->each->delete();
    echo 'OK';
    exit(0);
}

// Bersihkan sisa run sebelumnya.
User::where('email', $employerEmail)->get()->each->delete();

$seeker = User::where('email', 'seeker@lokerin.test')->firstOrFail();

$employer = User::factory()->employer()->create([
    'name' => 'Employer TF-28',
    'email' => $employerEmail,
]);

$company = Company::factory()->for($employer)->create([
    'name' => 'PT Selenium TF-28',
]);

$job = JobListing::factory()->for($company)->create([
    'title' => 'Selenium TF-28 - Software Engineer',
    'status' => JobStatus::Active,
    'published_at' => now(),
    'deadline' => now()->addMonth(),
]);

$application = Application::create([
    'job_listing_id' => $job->id,
    'user_id' => $seeker->id,
    'cover_letter' => 'Lamaran otomatis untuk pengujian Selenium TF-28.',
    'status' => ApplicationStatus::Pending,
]);

echo json_encode([
    'job_id' => $job->id,
    'job_title' => $job->title,
    'application_id' => $application->id,
    'employer_email' => $employer->email,
    'seeker_email' => $seeker->email,
    'seeker_name' => $seeker->name,
], JSON_UNESCAPED_UNICODE);
