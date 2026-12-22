<?php

namespace App\Modules\AdReview\Tests;

use App\Models\User;
use App\Modules\AdReview\Database\Seeders\AdRejectReasonSeeder;
use App\Modules\AdReview\Support\AdReviews;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Tests\AdTestSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** Sent ads of a person, the twelve reasons, and short ways for an admin and for people who report. Added by hand (batch 20). */
trait AdReviewTestSetup
{
    use AdTestSetup {
        AdTestSetup::setUp as setUpAds;
    }

    protected function setUp(): void
    {
        $this->setUpAds();
        $this->seed(AdRejectReasonSeeder::class);
    }

    /** An ad that everybody sees; whoever is signed in posts it. @param array<string, mixed> $over */
    private function liveAd(int $picture = 1, array $over = []): Ad
    {
        return AdReviews::approve((string) $this->sentAd($picture, $over)->getKey(), (string) User::factory()->create()->getKey());
    }

    private function as(User $user): static
    {
        $this->actingAs($user, 'web');
        $this->freshAccess();

        return $this;
    }

    private function reportIt(Ad $ad, string $reason = 'fraud', ?string $note = null): TestResponse
    {
        return $this->post(route('ads.report.store', $ad->slug), ['reason' => $reason, 'note' => $note]);
    }

    /** So many different people report it. */
    private function manyReport(Ad $ad, int $people = 3): void
    {
        for ($i = 0; $i < $people; $i++) {
            $this->as($this->newPerson())->reportIt($ad)->assertSessionHasNoErrors()->assertRedirect(route('ads.reported', $ad->slug));
        }
    }

    /** What the refuse form of the admin sends. @param array<string, mixed> $over @return array<string, mixed> */
    private function refusal(Ad $ad, string $reason, array $over = []): array
    {
        return $over + ['reason_key' => $reason, 'words' => '', 'seen' => AdReviews::version($ad)];
    }

    /** The newest notice of the ads this person got. */
    private function lastNotice(string $userId): string
    {
        return (string) json_encode(DB::table('notifications')->where('user_id', $userId)->where('channel', 'in_app')->orderByDesc('created_at')->orderByDesc('id')->first(), JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string, int> $over */
    private function rules(array $over): void
    {
        AdSettings::fake($over);
    }

    /** Words of the language files that are missing show as their keys. */
    private function assertWordsThere(TestResponse $page, string $where): void
    {
        $this->assertDoesNotMatchRegularExpression('/\b(ad_review|classifieds|ad_[a-z_]+|admin|ui|market)\.[a-z_]+(\.[a-z0-9_]+)*\b/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', (string) $page->getContent())), $where);
    }
}
