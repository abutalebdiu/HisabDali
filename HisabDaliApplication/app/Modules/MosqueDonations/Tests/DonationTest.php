<?php

namespace App\Modules\MosqueDonations\Tests;

use App\Modules\CommunityPeople\Support\People;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\MosqueDonations\Models\MosqueThing;
use App\Modules\MosqueDonations\Support\DonationException;
use App\Modules\MosqueDonations\Support\DonationReport;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosqueDonations\Support\DonationSettings;
use App\Modules\MosqueDonations\Support\Things;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.02 Money given to a mosque: the books, the funds, the yes that is asked, boxes, taking back. Added by hand (batch 30). */
class DonationTest extends TestCase
{
    use DonationSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDonations();
    }

    /** @return array<string, array{int, ?string}> code => [debit - credit, party] */
    private function books(MosqueDonation $d): array
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('e.voucher_id', $d->voucher_id)->get()->mapWithKeys(fn ($l) => [(string) $l->code => [(int) $l->debit - (int) $l->credit, $l->party_id]])->all();
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (DonationException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('mosque_donations.', $e->userMessage());
        }
    }

    public function test_a_gift_stands_in_the_books_with_its_giver(): void
    {
        $d = $this->gift(500);
        $id = (string) $this->donor->getKey();
        $cash = (string) DB::table('accounts')->where('id', $this->cash)->value('code');
        $this->assertSame([$cash => [50000, null], '4971' => [-50000, $id]], $this->books($d));
        $this->assertStringStartsWith('MD', (string) $d->voucher->number);

        $fitra = $this->gift(200, 'fitra', $this->member, ['zakat_yes' => true]);
        $this->assertSame([-20000, (string) $this->member->getKey()], $this->books($fitra)['4974']);
        $this->assertSame(['gift' => 50000, 'subscription' => 0, 'box' => 0, 'zakat' => 20000], Donations::figures($this->mosque, '2026-12-01', '2026-12-31'));
        $this->assertSame(0, array_sum(Donations::figures($this->mosque, '2026-11-01', '2026-11-30')));
    }

    public function test_the_change_log_does_not_say_how_much(): void
    {
        $this->gift(98765);
        $this->assertFalse(DB::table('audit_logs')->get()->contains(fn ($row) => str_contains(json_encode($row, JSON_UNESCAPED_UNICODE), '98765') || str_contains(json_encode($row, JSON_UNESCAPED_UNICODE), '৯৮,৭৬৫')));
    }

    public function test_without_a_name_and_with_a_hidden_one(): void
    {
        $a = $this->gift(100, 'gift', null, ['who' => 'nameless']);
        $b = $this->gift(200, 'gift', null, ['who' => 'nameless']);
        $c = $this->gift(300, 'gift', null, ['hide_name' => true]);
        $this->gift(400);
        $this->assertSame($a->voucher->party_id, $b->voucher->party_id);
        $this->assertTrue($a->hide_name && $c->hide_name);
        $this->assertSame([['party_id' => null, 'paisa' => 60000, 'kind' => 'gift'], ['party_id' => (string) $this->donor->getKey(), 'paisa' => 40000, 'kind' => 'gift']], Donations::names($this->mosque, '2026-12-01', '2026-12-31'));
        // The committee's own list still knows who gave the hidden one.
        $this->assertSame(70000, DonationReport::donors($this->mosque, '2026-12-01', '2026-12-31')[(string) $this->donor->getKey()]['total']);
    }

    public function test_a_new_donor_on_the_spot(): void
    {
        $data = ['who' => 'new', 'name' => 'রওশন আরা', 'mobile' => null, 'form_key' => (string) Str::uuid()];
        $d = $this->gift(100, 'gift', null, $data);
        $again = $this->gift(100, 'gift', null, $data);
        $this->assertSame($d->getKey(), $again->getKey());
        $this->assertSame(1, Party::query()->where('name', 'রওশন আরা')->count());
        $this->assertTrue(People::isNow($d->voucher->party, People::row($d->voucher->party), People::DONOR));
    }

    public function test_the_kind_proposes_its_fund(): void
    {
        $zakat = $this->fundOf(Fund::ZAKAT, 'যাকাত ফান্ড');
        $orphan = $this->fundOf(Fund::ORPHAN, 'এতিম ফান্ড');
        $this->assertSame([(string) $zakat->getKey(), (string) $orphan->getKey(), null], [$this->gift(500, 'zakat')->voucher->fund_id, $this->gift(300, 'orphan')->voucher->fund_id, $this->gift(200)->voucher->fund_id]);
        $this->assertSame([50000, 30000, 20000], [Funds::money((string) $this->mosque->getKey(), (string) $zakat->getKey()), Funds::money((string) $this->mosque->getKey(), (string) $orphan->getKey()), Funds::money((string) $this->mosque->getKey(), null)]);

        // Zakat into another fund on purpose: a yes is asked.
        $this->refused('zakat_fund', fn () => $this->gift(100, 'zakat', null, ['fund_id' => null]));
        $this->assertNull($this->gift(100, 'zakat', null, ['fund_id' => null, 'zakat_yes' => true])->voucher->fund_id);
        $this->refused('fund', fn () => $this->gift(100, 'gift', null, ['fund_id' => (string) Str::uuid()]));
    }

    public function test_zakat_without_its_own_fund_asks_for_a_yes(): void
    {
        $this->refused('zakat_fund', fn () => $this->gift(500, 'zakat'));
        $this->assertSame(0, MosqueDonation::query()->count());
        $this->assertNull($this->gift(500, 'zakat', null, ['zakat_yes' => true])->voucher->fund_id);
    }

    public function test_a_subscription_needs_an_agreement_and_a_name(): void
    {
        $this->refused('no_plan', fn () => $this->gift(200, 'subscription'));
        $this->refused('subscription_name', fn () => $this->gift(200, 'subscription', null, ['who' => 'nameless']));
        $stranger = $this->person('দোকানদার');
        $this->refused('who', fn () => $this->gift(200, 'gift', $stranger));
    }

    public function test_a_box_is_counted_by_two(): void
    {
        $box = fn (array $more = []) => Donations::box($this->mosque, $more + ['box' => 'জুমার দানবাক্স', 'paisa' => 245000, 'counted_by' => ['নুরুল হক', 'আবুল কাশেম'], 'notes' => [1000 => 2, 100 => 4, 50 => 1], 'account_id' => $this->cash, 'day' => DonationSettings::lastFriday()], $this->mosqueUserId);
        $this->refused('one_counter', fn () => $box(['counted_by' => ['নুরুল হক']]));
        $d = $box();
        $this->assertSame('2026-12-18', $d->voucher->voucher_date->toDateString());
        $this->assertNull($d->voucher->party_id);
        $this->assertSame(-245000, $this->books($d)['4973'][0]);
        $this->refused('box_twice', fn () => $box());
        $box(['twice_yes' => true]);
        $this->assertSame([], Donations::names($this->mosque, '2026-12-01', '2026-12-31'));
        $this->assertSame(490000, Donations::figures($this->mosque, '2026-12-18', '2026-12-18')['box']);
    }

    public function test_the_last_friday(): void
    {
        foreach (['2026-12-23' => '2026-12-18', '2026-12-25' => '2026-12-25', '2026-12-26' => '2026-12-25', '2026-12-31' => '2026-12-25'] as $today => $friday) {
            Carbon::setTestNow(Carbon::parse($today.' 11:00', 'Asia/Dhaka')->utc());
            $this->assertSame($friday, DonationSettings::lastFriday());
        }
    }

    public function test_taken_back_it_counts_no_more_from_whatever_page(): void
    {
        $d = $this->gift(500);
        Vouchers::reverse($d->voucher, 'ভুল করে দুবার লেখা হয়েছে', $this->mosqueUserId);
        $this->assertFalse($d->fresh()->counts());
        $this->assertSame(0, array_sum(Donations::figures($this->mosque, '2026-12-01', '2026-12-31')));
        $this->assertSame([], Donations::names($this->mosque, '2026-12-01', '2026-12-31'));
        $this->assertSame([], DonationReport::table($this->mosque, '2026-01-01', '2026-12-31', 'kind')['rows']);
        $this->assertSame([], DonationReport::donors($this->mosque, '2026-01-01', '2026-12-31'));
    }

    public function test_a_gift_whose_fund_has_spent_it_cannot_be_taken_back(): void
    {
        $fund = $this->fundOf(Fund::BUILDING, 'নির্মাণ');
        $d = $this->gift(500, 'gift', null, ['fund_id' => (string) $fund->getKey()]);
        $heading = SystemAccounts::ensure($this->mosque, '5979');
        Vouchers::create($this->mosque, 'expense', ['voucher_date' => '2026-12-23', 'fund_id' => (string) $fund->getKey()], [['line_kind' => 'account', 'account_id' => $heading->getKey(), 'amount_paisa' => 40000], ['line_kind' => 'payment', 'account_id' => $this->cash, 'amount_paisa' => 40000]], $this->mosqueUserId);

        try {
            Donations::reverse($d, 'ভুল করে লেখা হয়েছিল', $this->mosqueUserId);
            $this->fail();
        } catch (VoucherException $e) {
            $this->assertSame('fund_id', $e->field());
        }

        $this->assertTrue($d->fresh()->load('voucher')->counts());
    }

    public function test_the_report_adds_up_each_way(): void
    {
        $fund = $this->fundOf(Fund::ZAKAT, 'যাকাত ফান্ড');
        $this->gift(500, 'gift', null, ['day' => '2026-11-10']);
        $this->gift(300, 'zakat');
        $this->gift(200, 'other', null, ['kind_words' => 'ইফতার']);

        foreach (DonationReport::BY as $by) {
            $this->assertSame([100000, 3], [DonationReport::table($this->mosque, '2026-01-01', '2026-12-31', $by)['total'], DonationReport::table($this->mosque, '2026-01-01', '2026-12-31', $by)['n']], $by);
        }

        $this->assertSame(['2026-12' => 50000, '2026-11' => 50000], array_column(DonationReport::table($this->mosque, '2026-01-01', '2026-12-31', 'month')['rows'], 'paisa', 'key'));
        $this->assertSame([(string) $fund->getKey() => 30000, '' => 70000], collect(DonationReport::table($this->mosque, '2026-01-01', '2026-12-31', 'fund')['rows'])->sortBy('paisa')->pluck('paisa', 'key')->all());
        $this->assertSame(['দান', 'যাকাত', 'ইফতার'], array_column(DonationReport::statement($this->mosque, $this->donor, '2026-01-01', '2026-12-31', 'bn'), 'kind'));
    }

    public function test_closing_a_year_takes_nothing_back(): void
    {
        $this->gift(500);
        Posting::post(business: $this->mosque, date: '2026-12-23', lines: [['account' => '4971', 'debit' => 50000], ['account' => '3030', 'credit' => 50000]], source: ['type' => 'year_close', 'id' => (string) Str::uuid()], rule: 'year_close.v1', userId: $this->mosqueUserId, closing: true);
        $this->assertSame(50000, Donations::figures($this->mosque, '2026-12-01', '2026-12-31')['gift']);
        $this->assertCount(1, DonationReport::donors($this->mosque, '2026-12-01', '2026-12-31'));
    }

    public function test_a_gift_in_kind_has_no_voucher(): void
    {
        $data = ['who' => 'known', 'party_id' => (string) $this->donor->getKey(), 'got_on' => '2026-12-20', 'what' => 'চাল', 'how_much' => '২ বস্তা', 'worth_words' => 'প্রায় ৬ হাজার', 'form_key' => (string) Str::uuid()];
        $thing = Things::take($this->mosque, $data, $this->mosqueUserId);
        $this->assertSame($thing->getKey(), Things::take($this->mosque, $data, $this->mosqueUserId)->getKey());
        $second = Things::take($this->mosque, ['who' => 'nameless', 'got_on' => '2026-12-21', 'what' => 'কার্পেট'], $this->mosqueUserId);
        $this->assertSame([1, 2, null, true], [$thing->number, $second->number, $second->party_id, $second->hide_name]);
        $this->assertSame(0, DB::table('vouchers')->where('voucher_type', 'mosque_donation')->count());
        Things::cancel($thing, 'ভুল');
        $this->refused('cancelled', fn () => Things::cancel($thing, 'আবার'));
        $this->assertSame(2, MosqueThing::query()->count());
    }

    public function test_after_a_closed_mosque_the_private_words_go(): void
    {
        Donations::box($this->mosque, ['box' => 'বাক্স', 'paisa' => 1000, 'counted_by' => ['নুরুল হক', 'আবুল কাশেম'], 'account_id' => $this->cash, 'day' => '2026-12-18'], $this->mosqueUserId);
        Things::take($this->mosque, ['who' => 'nameless', 'got_on' => '2026-12-21', 'what' => 'কার্পেট'], $this->mosqueUserId);
        Donations::forget($this->mosqueUserId);
        $this->assertSame(1, MosqueThing::query()->count());
        DB::table('businesses')->where('id', $this->mosque->getKey())->update(['status' => 'closed']);
        Donations::forget($this->mosqueUserId);
        $this->assertSame([0, null], [MosqueThing::query()->count(), MosqueDonation::query()->value('counted_by')]);
        $this->assertSame(1000, Donations::figures($this->mosque, '2026-12-01', '2026-12-31')['box']);
    }
}
