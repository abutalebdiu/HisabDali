<?php

namespace App\Modules\Funds\Tests;

use App\Models\AuditLog;
use App\Models\JournalLine;
use App\Models\Voucher;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\FundMoves;
use App\Modules\Funds\Support\FundReport;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.05 Funds: add, close, put away; money moved between them; the accounts by fund. Added by hand (batch 30). */
class FundMoveTest extends TestCase
{
    use FundSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFunds();
    }

    private function move(?Fund $from, ?Fund $to, int $taka, ?string $key = null): Voucher
    {
        return FundMoves::move($this->mosque, $from?->getKey(), $to?->getKey(), $taka * 100, '2026-12-20', 'শুরুতে হাতে থাকা টাকা', $this->mosqueUserId, $key);
    }

    /** @param \Closure(): mixed $do */
    private function refused(string $why, \Closure $do): void
    {
        try {
            $do();
            $this->fail('Should have been refused: '.$why);
        } catch (VoucherException $e) {
            $this->assertSame($why, $e->codeKey);
            $this->assertStringNotContainsString('funds.errors', $e->getMessage());
        }
    }

    public function test_money_in_hand_is_said_to_be_zakat_and_no_cash_account_moves(): void
    {
        $this->came(8000);
        $zakat = $this->fund();
        $key = (string) Str::uuid();
        $voucher = $this->move(null, $zakat, 3000, $key);
        $again = $this->move(null, $zakat, 3000, $key);

        $this->assertSame($voucher->getKey(), $again->getKey());
        $this->assertStringStartsWith('MV', $voucher->number);
        $this->assertSame(300000, (int) $voucher->total_paisa);
        $this->assertSame([5000, 3000], [$this->has(), $this->has($zakat)]);
        $this->assertSame(800000, Vouchers::balance($this->account('1010')));
        $this->assertSame(0, Vouchers::balance($this->account('3050')));
        $this->assertSame([null, (string) $zakat->getKey()], JournalLine::query()->where('entry_id', $voucher->journal_entry_id)->orderBy('credit')->pluck('fund_id')->all());
        $this->refused('fund_short', fn () => $this->move(null, $zakat, 5001));
        $this->refused('fund_same', fn () => $this->move(null, null, 1));
    }

    public function test_nothing_leaves_a_closed_fund_until_it_is_opened_with_a_reason(): void
    {
        $zakat = $this->fund();
        $building = $this->fund(Fund::BUILDING);
        $this->came(1000, $zakat);
        $this->came(1000, $building);
        $this->assertTrue($zakat->closed);
        $this->assertFalse($building->closed);
        $this->refused('fund_closed', fn () => $this->move($zakat, $building, 100));
        $this->refused('fund_reason', fn () => FundBook::close($zakat, false, ''));

        FundBook::close($zakat, false, 'আলেম ও কমিটির সিদ্ধান্ত');
        $this->move($zakat->refresh(), $building, 100);
        $this->assertSame([900, 1100], [$this->has($zakat), $this->has($building)]);
        $log = AuditLog::query()->where('event', 'community.mosque.fund.opened')->sole();
        $this->assertSame('আলেম ও কমিটির সিদ্ধান্ত', $log->meta['reason']);
    }

    public function test_a_move_is_taken_back_unless_the_money_is_gone(): void
    {
        $this->came(1000);
        $zakat = $this->fund();
        $voucher = $this->move(null, $zakat, 600);
        $gave = $this->paid(500, $zakat, '5160');
        $this->refused('fund_short', fn () => Vouchers::reverse($voucher, 'ভুল হয়েছিল লেখাটা', $this->mosqueUserId));
        Vouchers::reverse($gave, 'ভুল হয়েছিল লেখাটা', $this->mosqueUserId);
        Vouchers::reverse($voucher->refresh(), 'ভুল হয়েছিল লেখাটা', $this->mosqueUserId);
        $this->assertSame([1000, 0], [$this->has(), $this->has($zakat)]);
    }

    public function test_a_fund_is_added_once_put_away_only_empty_and_ordered(): void
    {
        $key = (string) Str::uuid();
        $data = ['name' => 'মিনার', 'kind' => 'building', 'target_paisa' => 50000000, 'form_key' => $key];
        $one = FundBook::add($this->mosque, $data, $this->mosqueUserId);
        $this->assertSame($one->getKey(), FundBook::add($this->mosque, $data, $this->mosqueUserId)->getKey());
        $this->refused('fund_name_taken', fn () => FundBook::add($this->mosque, ['form_key' => (string) Str::uuid()] + $data, $this->mosqueUserId));
        $this->refused('fund_name_taken', fn () => FundBook::add($this->mosque, ['name' => 'সাধারণ ফান্ড', 'kind' => 'other'], $this->mosqueUserId));
        $two = $this->fund();
        FundBook::up($two);
        $this->assertSame([(string) $two->getKey(), (string) $one->getKey()], Funds::active($this->mosque)->map(fn ($f) => (string) $f->getKey())->all());

        $this->came(10, $two);
        $this->refused('fund_not_empty', fn () => FundBook::use($two, false));
        $this->paid(10, $two, '5160');
        FundBook::use($two, false);
        $this->assertSame(['', (string) $one->getKey()], array_keys(Funds::options($this->mosque)));
        $this->assertArrayHasKey((string) $two->getKey(), Funds::options($this->mosque, (string) $two->getKey()));
        $this->refused('fund', fn () => $this->move(null, $two, 1));
    }

    public function test_the_accounts_by_fund_add_up_to_the_money_of_the_mosque(): void
    {
        $this->came(2000, day: '2026-11-05');
        [$zakat, $building] = [$this->fund(), $this->fund(Fund::BUILDING)];
        $this->came(5000, $zakat, '4020');
        $this->came(3000, $building, '4090', money: '1030');
        $wrong = $this->came(400, $building, '4090');
        Vouchers::reverse($wrong, 'ভুল হয়েছিল লেখাটা', $this->mosqueUserId);
        $this->paid(1200);
        $this->paid(100, heading: '5140');
        $this->paid(900, $zakat, '5290');
        $this->move(null, $building, 250);
        // Two headings, partly paid: the money is laid on both by share.
        $shop = $this->person('দোকান', null, ['supplier']);
        CategoryVouchers::record($this->mosque, 'expense', ['voucher_date' => '2026-12-21', 'party_id' => (string) $shop->getKey(), 'lines' => [['account_id' => $this->account('5160'), 'amount_paisa' => 30000], ['account_id' => $this->account('5110'), 'amount_paisa' => 10000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 20000]], 'fund_id' => (string) $building->getKey()], $this->mosqueUserId);

        $rows = FundReport::month($this->mosque, '2026-12-01', '2026-12-31');
        $this->assertSame([null, (string) $zakat->getKey(), (string) $building->getKey()], array_column($rows, 'fund_id'));
        [$g, $z, $b] = $rows;
        $this->assertSame([200000, 0, 130000, 0, 25000, 45000], [$g['opening'], $g['in_total'], $g['out_total'], $g['moved_in'], $g['moved_out'], $g['closing']]);
        $this->assertSame(['5110' => 120000, '' => 10000], collect($g['out'])->mapWithKeys(fn ($h) => [(string) $h['code'] => $h['paisa']])->all());
        $this->assertSame([0, 500000, 90000, 410000], [$z['opening'], $z['in_total'], $z['out_total'], $z['closing']]);
        // What was taken back is no income and no cost.
        $this->assertSame([300000, 20000, 25000, 305000], [$b['in_total'], $b['out_total'], $b['moved_in'], $b['closing']]);
        $this->assertEqualsCanonicalizing([15000, 5000], array_column($b['out'], 'paisa'));

        foreach ($rows as $r) {
            $this->assertSame($r['closing'], $r['opening'] + $r['in_total'] - $r['out_total'] + $r['moved_in'] - $r['moved_out']);
        }

        $whole = FundReport::whole($rows);
        $this->assertSame(Vouchers::balance($this->account('1010')) + Vouchers::balance($this->account('1030')), $whole['closing']);
        $this->assertSame($whole['moved_in'], $whole['moved_out']);
        // A later day of taking back stands where the ledger puts it; another month has nothing of this.
        $this->assertSame(200000, FundReport::month($this->mosque, '2026-11-01', '2026-11-30')[0]['closing']);
    }
}
