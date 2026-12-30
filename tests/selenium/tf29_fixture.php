<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

/**
 * Fixture TF-29 (Pengelolaan Pengguna) untuk automation testing Selenium + pytest.
 *
 * Hanya membuat dan mengelola akun khusus testing agar akun pengguna asli
 * maupun akun Admin tidak pernah diubah atau dihapus.
 *
 * Mode:
 *   php tf29_fixture.php setup
 *   php tf29_fixture.php status <email>
 *   php tf29_fixture.php set-status <email> <0|1>
 *   php tf29_fixture.php cleanup
 */

require __DIR__ . '/../../vendor/autoload.php';

$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$mode = $argv[1] ?? 'setup';

$activeEmail = 'tf29.seeker.aktif@lokerin.test';
$inactiveEmail = 'tf29.employer.nonaktif@lokerin.test';
$allowedEmails = [$activeEmail, $inactiveEmail];

$formatUser = static fn (User $user): array => [
    'id' => $user->id,
    'name' => $user->name,
    'email' => $user->email,
    'phone' => $user->phone,
    'role' => $user->role->value,
    'role_label' => $user->role->label(),
    'is_active' => (bool) $user->is_active,
    'status_label' => $user->is_active ? 'Aktif' : 'Nonaktif',
    'created_at_formatted' => $user->created_at->translatedFormat('d M Y'),
];

if ($mode === 'setup') {
    User::whereIn('email', $allowedEmails)->delete();

    $activeUser = User::create([
        'name' => 'Budi Testing TF29',
        'email' => $activeEmail,
        'phone' => '081234567890',
        'role' => UserRole::JobSeeker,
        'is_active' => true,
        'email_verified_at' => now(),
        'password' => Hash::make('password'),
    ]);

    $inactiveUser = User::create([
        'name' => 'Siti Testing TF29',
        'email' => $inactiveEmail,
        'phone' => '081298765432',
        'role' => UserRole::Employer,
        'is_active' => false,
        'email_verified_at' => now(),
        'password' => Hash::make('password'),
    ]);

    echo json_encode([
        'active_user' => $formatUser($activeUser->fresh()),
        'inactive_user' => $formatUser($inactiveUser->fresh()),
    ], JSON_UNESCAPED_UNICODE);
    exit(0);
}

if ($mode === 'status') {
    $email = $argv[2] ?? '';
    if (! in_array($email, $allowedEmails, true)) {
        fwrite(STDERR, "Email tidak termasuk akun fixture TF-29.\n");
        exit(1);
    }

    $user = User::where('email', $email)->firstOrFail();
    echo json_encode($formatUser($user), JSON_UNESCAPED_UNICODE);
    exit(0);
}

if ($mode === 'set-status') {
    $email = $argv[2] ?? '';
    $value = $argv[3] ?? '';
    if (! in_array($email, $allowedEmails, true) || ! in_array($value, ['0', '1'], true)) {
        fwrite(STDERR, "Argumen set-status tidak valid.\n");
        exit(1);
    }

    $user = User::where('email', $email)->firstOrFail();
    $user->update(['is_active' => $value === '1']);
    echo json_encode($formatUser($user->fresh()), JSON_UNESCAPED_UNICODE);
    exit(0);
}

if ($mode === 'cleanup') {
    User::whereIn('email', $allowedEmails)->delete();
    echo json_encode(['deleted' => true]);
    exit(0);
}

fwrite(STDERR, "Mode tidak dikenal: {$mode}\n");
exit(1);
