<?php

namespace App\Modules\IdentityChecks\Tests;

use App\Models\User;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use App\Modules\IdentityChecks\Support\IdentityPapers;
use App\Modules\IdentityChecks\Support\IdentitySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** A person with a proved mobile, drawn pictures and made-up NIDs, and short ways to a check that waits and to a mark. Added by hand (batch 22). */
trait IdentityTestSetup
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        IdentitySettings::fake();
        AdSettings::fake();
    }

    protected function tearDown(): void
    {
        IdentitySettings::fake(null);
        AdSettings::fake(null);
        $this->travelBack();
        parent::tearDown();
    }

    /** @param array<string, mixed> $over */
    private function somebody(array $over = []): User
    {
        return User::factory()->create($over + ['district' => 'dhaka', 'upazila' => 'সাভার']);
    }

    private function signIn(User $user): User
    {
        auth('admin')->logout();
        auth('web')->logout();
        session()->flush();
        $this->freshAccess();
        $this->actingAs($user, 'web');

        return $user;
    }

    /** A drawn picture; each seed is another one. */
    private function drawn(int $seed = 1, int $width = 900, int $height = 600): UploadedFile
    {
        mt_srand($seed);
        $image = imagecreatetruecolor($width, $height);

        for ($i = 0; $i < 20; $i++) {
            imagefilledrectangle($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, $width), mt_rand(0, $height), imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }

        ob_start();
        imagejpeg($image, null, 80);

        return UploadedFile::fake()->createWithContent('picture'.$seed.'.jpg', (string) ob_get_clean());
    }

    /** @return array<string, UploadedFile> */
    private function papers(): array
    {
        return ['front' => $this->drawn(1), 'back' => $this->drawn(2), 'selfie' => $this->drawn(3)];
    }

    /** What the form sends, with Bangla digits. @param array<string, mixed> $over @return array<string, mixed> */
    private function form(array $over = []): array
    {
        return array_replace(['name' => 'মোঃ সোহেল রানা', 'nid_no' => '৯৯৮ ৭৬৫ ৪৩২১', 'birth_date' => '1995-04-10', 'papers' => $this->papers(), 'agree' => '1'], $over);
    }

    private function waiting(User $user, string $nid = '9987654321'): IdentityCheck
    {
        return IdentityChecks::send($user, ['name' => 'মোঃ সোহেল রানা', 'nid' => $nid, 'birth_date' => '1995-04-10'], $this->papers());
    }

    private function verified(User $user, string $nid = '9987654321'): IdentityCheck
    {
        return IdentityChecks::verify($this->waiting($user, $nid), $nid, (string) User::factory()->create()->id);
    }

    private function pictureFiles(): int
    {
        return count(IdentityPapers::disk()->allFiles('platform/identity'));
    }

    private function heard(User $user, string $type): int
    {
        return DB::table('notifications')->where('user_id', $user->getKey())->where('type', $type)->where('channel', 'in_app')->count();
    }

    /** What a check leaves in the database, the change log and the notices, as one text. */
    private function everythingWritten(): string
    {
        return json_encode([DB::table('identity_checks')->get(), DB::table('audit_logs')->get(), DB::table('notifications')->get(), DB::table('sessions')->get()], JSON_UNESCAPED_UNICODE);
    }
}
