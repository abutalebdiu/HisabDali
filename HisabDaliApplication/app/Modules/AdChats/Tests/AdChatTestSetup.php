<?php

namespace App\Modules\AdChats\Tests;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Tests\AdTestSetup;
use App\Modules\ShopChats\Support\ChatSettings;
use Illuminate\Testing\TestResponse;

/** The poster of AdTestSetup with a live ad, somebody who asks about it, and short ways between the two. Added by hand (batch 20). */
trait AdChatTestSetup
{
    use AdTestSetup {
        setUp as setUpAds;
        tearDown as tearDownAds;
    }

    private const NUMBER = '01812345679';

    private User $asker;

    protected function setUp(): void
    {
        $this->setUpAds();
        ChatSettings::fake();
        $this->asker = $this->newPerson(['name' => 'করিম শেখ', 'mobile' => '+8801755667788']);
    }

    protected function tearDown(): void
    {
        ChatSettings::fake(null);
        $this->tearDownAds();
    }

    /** An ad everybody sees, with a number of its own. @param array<string, mixed> $over columns of ads */
    private function liveAd(array $over = [], int $picture = 1): Ad
    {
        $this->as($this->person);
        $ad = $this->sentAd($picture);
        $ad->forceFill($over + ['state' => Ad::LIVE, 'live_at' => now(), 'listed_at' => now(), 'expires_at' => now()->addDays(60), 'contact_mobile' => '+8801812345679', 'whatsapp' => true])->save();

        return $ad->refresh();
    }

    private function as(User $user): void
    {
        $this->actingAs($user, 'web');
        $this->freshAccess();
    }

    /** Neither the number of the ad nor those of the two, in any writing. */
    private function assertNoNumber(TestResponse|string $page): void
    {
        $html = is_string($page) ? $page : (string) $page->getContent();

        foreach ([self::NUMBER, '01712345678', '01755667788'] as $number) {
            $this->assertStringNotContainsString(substr($number, 1), $html);
            $this->assertStringNotContainsString(strtr(substr($number, 1), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])), $html);
        }
    }

    private function ban(User $user): AdSanction
    {
        $row = new AdSanction;
        $row->forceFill(['user_id' => $user->getKey(), 'kind' => AdSanction::BANNED, 'reason' => 'পরীক্ষা', 'from_at' => now()->subMinute(), 'until_at' => now()->addDays(9)])->save();

        return $row;
    }

    private function writeTo(Ad $ad, string $body = 'ভাই, এটা কি এখনো আছে?', array $over = []): TestResponse
    {
        return $this->post(route('account.ad_chats.store', $ad->getKey()), $over + ['body' => $body]);
    }

    private function talk(?Ad $ad = null, string $body = 'ভাই, এটা কি এখনো আছে?'): AdChat
    {
        $ad ??= $this->liveAd();
        $this->as($this->asker);
        $this->writeTo($ad, $body)->assertSessionHasNoErrors()->assertRedirect();

        return AdChat::query()->where('ad_id', $ad->getKey())->where('buyer_id', $this->asker->getKey())->sole();
    }

    /** No name of a word left on the page. */
    private function assertNoMissingWords(string $url): void
    {
        $html = strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $this->get($url)->assertOk()->getContent()));
        $this->assertDoesNotMatchRegularExpression('/\b(ad_chat|shop_chat|classifieds|ads_public|market|site|account)\.[a-z_]+/', $html, $url);
    }
}
