<?php

namespace App\Modules\MosqueDonations\Tests;

use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\MosqueDonations\Support\DonationException;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosqueDonations\Support\Subscriptions;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\RegularDues\Support\DuesException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.02 Subscriptions: what came is read from the books, the sheet writes one voucher each. Added by hand (batch 30). */
class SubscriptionTest extends TestCase
{
    use DonationSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDonations();
    }

    /** @param array<string, mixed> $more */
    private function agree(Party $who, int $taka = 200, array $more = []): array
    {
        Subscriptions::start($this->mosque, $more + ['who' => 'known', 'party_id' => (string) $who->getKey(), 'paisa' => $taka * 100, 'freq' => 'monthly', 'from' => '2026-10-01'], $this->mosqueUserId);

        return $this->row($who);
    }

    private function row(Party $who): array
    {
        return Subscriptions::one($this->mosque, $who);
    }

    public function test_money_of_a_subscription_opens_and_closes_months(): void
    {
        $row = $this->agree($this->member);
        $this->assertSame(60000, $row['state']['owed']);
        $this->assertSame('এখনো কিছু আসেনি', Subscriptions::until($row));
        $d = $this->gift(400, 'subscription', $this->member);
        $row = $this->row($this->member);
        $this->assertSame([20000, '2026-11-01'], [$row['state']['owed'], $row['state']['paid_until']]);
        $this->assertSame('নভেম্বর ২০২৬ পর্যন্ত এসেছে', Subscriptions::until($row));
        $this->assertSame('ডিসেম্বর ২০২৬', Subscriptions::missing($row));
        // A gift of the same person is no subscription.
        $this->gift(1000, 'gift', $this->member);
        $this->assertSame(20000, $this->row($this->member)['state']['owed']);
        Vouchers::reverse($d->voucher, 'ভুল মানুষের নামে লেখা', $this->mosqueUserId);
        $this->assertSame(60000, $this->row($this->member)['state']['owed']);
    }

    public function test_the_text_to_remind_is_kind(): void
    {
        $text = Subscriptions::reminder($this->mosque, $this->agree($this->member));
        $this->assertStringContainsString('অক্টোবর ২০২৬, নভেম্বর ২০২৬, ডিসেম্বর ২০২৬', $text);

        foreach (['বকেয়া', 'পাওনা', 'দেনা', '৳', '{', ':name', ':months'] as $word) {
            $this->assertStringNotContainsString($word, $text);
        }

        $this->gift(600, 'subscription', $this->member);
        $this->assertStringContainsString('নিয়মিত', Subscriptions::reminder($this->mosque, $this->row($this->member)));
    }

    public function test_change_let_off_and_end(): void
    {
        $row = $this->agree($this->member, 200, ['opening_paisa' => 10000]);
        $this->assertSame(70000, $row['state']['owed']);
        Subscriptions::change($row['now'], $this->member, 30000, 'monthly', '2026-12-01', $this->mosqueUserId);
        $this->assertSame(80000, $this->row($this->member)['state']['owed']);
        Subscriptions::letOff($this->mosque, $this->member, '2026-11-01', 'অসুস্থ ছিলেন');
        $this->assertSame(60000, $this->row($this->member)['state']['owed']);
        Subscriptions::letOff($this->mosque, $this->member, '2026-11-01', null);
        $this->assertSame(80000, $this->row($this->member)['state']['owed']);

        try {
            Subscriptions::letOff($this->mosque, $this->member, '2026-11-02', 'ভুল দিন');
            $this->fail();
        } catch (DonationException $e) {
            $this->assertSame('day', $e->reason);
        }

        Subscriptions::stop($this->row($this->member)['now'], $this->member, '2026-12-22');
        $row = $this->row($this->member);
        $this->assertNull($row['now']);
        $this->assertTrue(Subscriptions::open($row));
        $this->agree($this->member, 100, ['from' => '2026-12-23']);
        $this->expectException(DuesException::class);
        $this->agree($this->member);
    }

    public function test_the_sheet_writes_one_voucher_for_each(): void
    {
        $this->agree($this->member);
        $this->agree($this->donor, 500);
        $stranger = $this->person('দোকানদার');
        $key = (string) Str::uuid();
        $rows = [(string) $this->member->getKey() => ['paisa' => 60000, 'seen' => 0], (string) $this->donor->getKey() => ['paisa' => 50000, 'seen' => 0], (string) $stranger->getKey() => ['paisa' => 100, 'seen' => 0]];
        $out = Subscriptions::collect($this->mosque, $rows, $this->cash, '2026-12-23', null, $key, $this->mosqueUserId);
        $this->assertCount(2, $out['saved']);
        $this->assertSame([(string) $stranger->getKey()], array_keys($out['errors']));
        // The same paper sent twice: nothing new.
        $this->assertCount(2, Subscriptions::collect($this->mosque, $rows, $this->cash, '2026-12-23', null, $key, $this->mosqueUserId)['saved']);
        $this->assertSame(2, MosqueDonation::query()->where('sheet_key', $key)->count());
        $this->assertSame(110000, Donations::figures($this->mosque, '2026-12-23', '2026-12-23')['subscription']);
        $this->assertSame(0, $this->row($this->member)['state']['owed']);

        // Another collector's paper, opened before: the row is not written again by itself.
        $late = Subscriptions::collect($this->mosque, [(string) $this->member->getKey() => ['paisa' => 60000, 'seen' => 0]], $this->cash, '2026-12-23', null, (string) Str::uuid(), $this->mosqueUserId);
        $this->assertSame([], $late['saved']);
        $this->assertCount(1, $late['errors']);
    }

    public function test_search_finds_by_number_and_digits(): void
    {
        $this->agree($this->member);
        $this->agree($this->donor);
        $rows = Subscriptions::rows($this->mosque);
        $n = (int) $rows[(string) $this->member->getKey()]['person']->number;
        $find = fn (string $q, bool $mobiles = true) => Subscriptions::search($rows, $q, $mobiles)->pluck('party.name')->all();
        $this->assertSame(['আব্দুল করিম'], $find('উত্তর'));
        $this->assertSame(['আব্দুল করিম'], $find(strtr((string) $n, ['1' => '১'])));
        $this->assertSame(['শফিকুর রহমান'], $find('০১৭১১০০০৯২১'));
        $this->assertSame([], $find('০১৭১১০০০৯২১', false));
        $this->assertSame(2, DuePlans::of($this->mosque, DuePlans::SUBSCRIPTION)->count());
    }

    public function test_the_change_log_names_no_sum(): void
    {
        $this->agree($this->member, 7654);
        $rows = DB::table('audit_logs')->where('event', 'like', 'community.mosque.subscription.%')->get();
        $this->assertCount(1, $rows);
        $this->assertStringNotContainsString('7654', json_encode($rows, JSON_UNESCAPED_UNICODE));
    }
}
