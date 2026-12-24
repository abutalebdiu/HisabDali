<?php

namespace App\Modules\Funds\Tests;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Flats\Tests\BuildingSetup;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\FundMoves;
use App\Modules\Funds\Support\Funds;
use App\Modules\Funds\Support\ReserveFund;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M50.04 The funds of a building: its own kinds, words and permissions, and the page of the reserve fund. Added by hand (batch 31). */
class BuildingFundsTest extends TestCase
{
    use BuildingSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBuilding();
    }

    /** The page without its menu. */
    private function main(TestResponse $page): string
    {
        return (string) preg_replace('/^.*<main|<\/main>.*$/s', '', (string) $page->getContent());
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->building->getKey())->where('code', $code)->sole()->getKey();
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        preg_match_all('/\b(funds|reports|vouchers|community_works)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $page->getContent())), $keys);
        $this->assertSame([], $keys[0]);

        return $page;
    }

    /** @param array<string, mixed> $more */
    private function write(string $type, int $taka, ?Fund $fund, string $heading, string $day, array $more = []): Voucher
    {
        return CategoryVouchers::record($this->building, $type, $more + ['voucher_date' => $day, 'lines' => [['account_id' => $this->account($heading), 'amount_paisa' => $taka * 100]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => $taka * 100]], 'fund_id' => $fund?->getKey()], $this->buildingUserId);
    }

    /** M51.04 (batch 32): the statement of a fund is for a building too, with no word of a donor. */
    public function test_the_statement_of_the_reserve_fund(): void
    {
        $fund = FundBook::reserve($this->building, $this->buildingUserId);
        $this->write('income', 700, $fund, '4090', '2026-12-10');
        $this->write('expense', 200, $fund, '5110', '2026-12-12');
        $page = $this->complete($this->get(route('panel.funds.statement', [$fund, 'period' => 'this_month'])))->assertSee('৳৭০০.০০')->assertSee('৳৫০০.০০');
        $this->assertSame(0, preg_match('/যাকাত|মসজিদ|দাতা/u', $this->main($page)));
    }

    public function test_only_kinds_of_a_building_are_offered_and_no_word_of_a_mosque(): void
    {
        $this->assertSame(['reserve', 'other'], Funds::kinds($this->building));

        foreach (['index', 'create', 'move', 'report', 'reserve'] as $page) {
            $this->assertSame(0, preg_match('/যাকাত|মসজিদ|এতিম|আলেম/u', $this->main($this->complete($this->get(route('panel.funds.'.$page))))), $page);
        }

        $this->get(route('panel.funds.index'))->assertSee('সাধারণ ফান্ড')->assertSee(route('panel.funds.create', ['kind' => 'reserve']), false);
        $form = ['name' => 'যাকাত', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.funds.store'), $form + ['kind' => 'zakat'])->assertSessionHasErrors('kind');
        $this->post(route('panel.funds.store'), ['name' => 'রিজার্ভ ফান্ড', 'kind' => 'reserve', 'target' => '৫,০০,০০০'] + $form)->assertSessionHasNoErrors();
        $fund = Fund::query()->sole();
        $this->assertSame([true, 50000000], [$fund->closed, $fund->target_paisa]);
        $this->assertTrue(AuditLog::query()->where('event', 'community.building.fund.created')->exists());
        $this->complete($this->get(route('panel.funds.show', $fund)))->assertDontSee('আলেম')->assertSee('কমিটি ও মালিকদের মত নিন');
    }

    public function test_the_reserve_fund_is_made_once_and_taken_out_again(): void
    {
        $fund = FundBook::reserve($this->building, $this->buildingUserId);
        $this->assertTrue($fund->closed);
        $this->assertSame((string) $fund->getKey(), (string) FundBook::reserve($this->building, $this->buildingUserId)->getKey());
        FundBook::use($fund, false);
        $this->assertSame([(string) $fund->getKey(), true], [(string) ($again = FundBook::reserve($this->building, $this->buildingUserId))->getKey(), $again->active]);
        $this->assertSame(1, Fund::query()->count());
    }

    public function test_nothing_leaves_the_reserve_until_somebody_opens_it_with_a_reason(): void
    {
        $fund = FundBook::reserve($this->building, $this->buildingUserId);
        $this->write('income', 5000, $fund, '4090', '2026-12-10');
        $form = ['from_fund' => (string) $fund->getKey(), 'to_fund' => '', 'amount' => '১,০০০', 'day' => '2026-12-20', 'why' => 'গার্ডের বেতন দিতে', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.funds.move.store'), $form)->assertSessionHasErrors('from_fund');
        $this->post(route('panel.funds.closed', $fund), ['closed' => '0'])->assertSessionHasErrors('why');
        $this->post(route('panel.funds.closed', $fund), ['closed' => '0', 'why' => 'সভার সিদ্ধান্ত'])->assertSessionHasNoErrors();
        $this->post(route('panel.funds.move.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(400000, Funds::money((string) $this->building->getKey(), (string) $fund->getKey()));

        // The voucher of the move opens for a building too, and is taken back there.
        $voucher = Voucher::query()->where('voucher_type', 'fund_move')->sole();
        $this->assertSame('community.building.fund.view', VoucherAccess::viewKey('fund_move'));
        $this->complete($this->get(route('panel.vouchers.show', $voucher)))->assertSee('রিজার্ভ ফান্ড থেকে সাধারণ ফান্ড');
        $this->assertNull(VoucherAccess::reverseBlock($voucher));
        $this->assertContains('fund_move', SyncEntities::voucherTypesSeen($this->building, ['community.building.fund.view']));
        $this->assertNotContains('fund_move', SyncEntities::voucherTypesSeen($this->building, ['community.mosque.fund.view']));
        $this->post(route('panel.funds.move.undo', $voucher), ['why' => 'ভুল করে সরানো'])->assertSessionHasNoErrors();
        $this->assertSame(500000, Funds::money((string) $this->building->getKey(), (string) $fund->getKey()));
    }

    public function test_the_page_of_the_reserve_fund_by_year_and_by_work(): void
    {
        $this->complete($this->get(route('panel.funds.reserve')))->assertSee('এখনো রিজার্ভ ফান্ড খোলা হয়নি');
        $fund = FundBook::reserve($this->building, $this->buildingUserId);
        FundBook::change($fund, ['name' => $fund->name, 'target_paisa' => 10000000]);
        $this->get(route('panel.funds.show', [$fund, 'page' => ['x']]))->assertOk();
        $work = Works::save($this->building, Works::BUILDING, null, ['name' => 'লিফট বদল', 'starts_on' => '2026-11-01', 'started' => true, 'fund_id' => (string) $fund->getKey(), 'form_key' => (string) Str::uuid()], $this->buildingUserId);
        $this->write('income', 20000, $fund, '4090', '2025-06-01');
        $this->write('income', 1000, null, '4090', '2025-06-01');
        FundMoves::move($this->building, null, (string) $fund->getKey(), 100000, '2025-07-01', 'আগের রিজার্ভ', $this->buildingUserId);
        $this->write('income', 30000, $fund, '4090', '2026-03-01');
        $this->write('expense', 12000, $fund, '5160', '2026-11-10', ['operation_id' => (string) $work->getKey()]);
        $this->write('expense', 500, $fund, '5160', '2026-11-12');
        $wrong = $this->write('expense', 700, $fund, '5160', '2026-11-13');
        Vouchers::reverse($wrong, 'দুবার লেখা হয়েছিল', $this->buildingUserId);

        $this->assertSame([['year' => 2026, 'in' => 3000000, 'out' => 1250000, 'end' => 3850000], ['year' => 2025, 'in' => 2100000, 'out' => 0, 'end' => 2100000]], ReserveFund::years($fund));
        $this->assertSame([[(string) $work->getKey(), 1200000], [null, 50000]], array_map(fn (array $r) => [$r['id'], $r['paisa']], ReserveFund::works($fund)));
        $this->complete($this->get(route('panel.funds.reserve')))->assertSee('৳৩৮,৫০০.০০')->assertSee('লিফট বদল')->assertSee('(৫১%)');
        $this->complete($this->get(route('panel.funds.reserve', ['paper' => 1])))->assertSee('লিফট বদল');
        $this->complete($this->get(route('panel.funds.report')))->assertSee('রিজার্ভ ফান্ড');
        $this->complete($this->get(route('panel.funds.report.building')))->assertSee('রিজার্ভ ফান্ড');
        $this->get(route('panel.funds.report.building', ['export' => 'xlsx']))->assertOk();
    }

    public function test_the_forms_of_a_building_take_the_fund(): void
    {
        $fund = FundBook::reserve($this->building, $this->buildingUserId);

        foreach (['panel.expenses.create', 'panel.transfers.create'] as $name) {
            $this->get(route($name))->assertOk()->assertSee('name="fund_id"', false)->assertSee((string) $fund->getKey(), false)->assertSee('রিজার্ভের টাকা থেকে খরচ হলে');
        }
    }

    public function test_who_may_see_and_who_may_change(): void
    {
        $fund = FundBook::reserve($this->building, $this->buildingUserId);
        $this->asBuildingStaff('data_entry');
        $this->get(route('panel.funds.index'))->assertOk()->assertDontSee(route('panel.funds.create'), false);
        $this->get(route('panel.funds.reserve'))->assertOk();
        $this->get(route('panel.funds.move'))->assertForbidden();
        $this->post(route('panel.funds.closed', $fund), ['closed' => '0', 'why' => 'চেষ্টা করছি'])->assertForbidden();
        $this->asBuildingStaff('viewer', ['community.building.fund.view']);
        $this->get(route('panel.funds.index'))->assertForbidden();
        $this->signInOwner('mosque');
        $this->assertNotSame(200, $this->get(route('panel.funds.reserve'))->getStatusCode());
        $this->get(route('panel.funds.show', $fund))->assertNotFound();
    }

    public function test_in_english_no_words_are_missing(): void
    {
        $this->withSession(['locale' => 'en']);
        $fund = FundBook::add($this->building, ['name' => 'Reserve', 'kind' => Fund::RESERVE], $this->buildingUserId);
        $this->write('income', 100, $fund, '4090', '2026-12-10');

        foreach (['index', 'create', 'move', 'report', 'reserve'] as $name) {
            $this->assertSame(0, preg_match('/ফান্ড|টাকা সরান|zakat|mosque|scholar/ui', $this->main($this->complete($this->get(route('panel.funds.'.$name))))), $name);
        }

        $this->complete($this->get(route('panel.funds.reserve', ['paper' => 1])));
    }
}
