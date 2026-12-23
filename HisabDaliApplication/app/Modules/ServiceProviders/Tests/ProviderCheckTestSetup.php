<?php

namespace App\Modules\ServiceProviders\Tests;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Modules\ServiceProviders\Support\ProviderPictures;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** M81.10 Drawn pictures, made up numbers, and short ways between a provider and an admin. Added by hand (batch 23). */
trait ProviderCheckTestSetup
{
    use ProviderTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake((string) SellerSettings::get('paper_disk'));
        $this->startProviderClock();
    }

    protected function tearDown(): void
    {
        $this->stopProviderClock();
        parent::tearDown();
    }

    private function drawn(int $side = 800): UploadedFile
    {
        return UploadedFile::fake()->image('ছবি.jpg', $side, $side);
    }

    private function asOwner(Provider $p): User
    {
        auth('admin')->logout();
        $owner = $p->business->owner;
        $this->freshAccess();
        $this->actingAs($owner, 'web')->withSession([CurrentBusiness::SESSION_KEY => $p->business_id]);

        return $owner;
    }

    /** An admin nobody is signed in as: decides without the pages, and hears of things. */
    private function checker(): string
    {
        $user = User::factory()->create();
        (new PlatformAdmin(['mobile' => $user->mobile, 'roles' => ['verification'], 'reason' => 'পরীক্ষার জন্য']))->forceFill(['user_id' => $user->id, 'name' => $user->name, 'status' => 'active'])->save();

        return (string) $user->id;
    }

    private function verifyOwner(Provider $p): void
    {
        (new IdentityCheck)->forceFill(['number' => 'IT-'.fake()->unique()->numerify('########'), 'user_id' => $p->business->owner_id, 'state' => IdentityCheck::VERIFIED, 'sent_at' => now(), 'decided_at' => now()])->save();
    }

    private function paper(Provider $p, string $kind): ?ProviderPaper
    {
        return ProviderPaper::query()->where('service_provider_id', $p->getKey())->where('kind', $kind)->orderByDesc('sent_at')->orderByDesc('id')->first();
    }

    private function files(): int
    {
        return count(ProviderPictures::disk()->allFiles('platform/service_providers'));
    }

    private function heard(string $userId, string $type = 'service.provider_state'): int
    {
        return DB::table('notifications')->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }

    /** A police clearance that passed, dated so many months ago. */
    private function clearance(Provider $p, int $months = 1): ProviderPaper
    {
        $paper = (new ProviderPaper)->forceFill(['service_provider_id' => $p->getKey(), 'kind' => 'police', 'state' => 'passed', 'issued_on' => now('Asia/Dhaka')->subMonths($months)->toDateString(), 'sent_at' => now(), 'decided_at' => now()]);
        $paper->save();

        return $paper;
    }
}
