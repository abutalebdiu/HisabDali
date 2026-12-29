<?php

namespace App\Modules\BrickCosts\Tests;

use App\Models\Membership;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\BrickCosts\Support\CoalUses;
use App\Modules\BrickCosts\Support\Costs;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\KilnWork;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\BrickSeasons\Tests\KilnSetup;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Entries;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.02 Costs of a season, coal burnt out of the stock, and the report that says what the ledger says. Added by hand (batch 42). */
class BrickCostTest extends TestCase
{
    use KilnSetup, RefreshDatabase;

    private BrickSeason $now;

    private function begin(): void
    {
        $this->actingAs($this->user);
        CurrentBusiness::set($this->business, Membership::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('user_id', $this->user->id)->first());
        $this->cashIn();
        $this->now = $this->season();
    }

    /** @param array<string, mixed> $more */
    private function cost(string $kind, int $taka, array $more = [], ?BrickSeason $season = null): Voucher
    {
        return Costs::write($this->business, $season ?? $this->now, $more + ['kind' => $kind, 'paisa' => $taka * 100, 'day' => '2027-01-10', 'pay' => 'now', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], (string) $this->user->id);
    }

    private function coal(string $unit, float $qty, int $taka): Item
    {
        return ItemBook::create(['item_type' => 'goods', 'name' => 'Coal', 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', $unit)->value('id'), 'track_stock' => true, 'buy_price' => (string) ($taka / $qty), 'sell_price' => '0', 'opening_qty' => (string) $qty, 'opening_rate' => (string) ($taka / $qty)]);
    }

    /** All that stands on costs with this season, straight from the ledger. */
    private function ledger(BrickSeason $s): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.operation_id', $s->operation_id)->where('a.account_type', 'expense')->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
    }

    public function test_costs_stand_on_their_headings_and_the_report_is_the_ledger(): void
    {
        $this->begin();
        $this->raw($this->now, 20000);
        $lot = $this->load($this->now, 10000);
        KilnWork::out($lot, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'good' => 8000, 'broken' => 2000], (string) $this->user->id);
        $this->cost('coal', 30000, ['qty' => '2', 'unit' => 'ton', 'lot' => (string) $lot->id]);
        $this->cost('coal', 8000);
        $this->cost('soil', 6000, ['qty' => '12', 'unit' => 'truck', 'day' => '2026-12-05']);
        $this->cost('land', 5000);
        $owed = $this->cost('truck', 4000, ['pay' => 'owed', 'who' => 'Truck man', 'account_id' => null]);
        $this->assertSame([3800000, 600000, 400000, 500000], [$this->net('5951'), $this->net('5952'), $this->net('5120'), $this->net('5290')]);
        $this->assertSame(-400000, $this->net('2010'));
        $this->assertSame((string) $this->now->operation_id, (string) $owed->operation_id);
        // Written on the common page with the season on it: in the report too, and said so.
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2027-01-09', 'operation_id' => $this->now->operation_id, 'lines' => [['account_id' => DB::table('accounts')->where('business_id', $this->business->id)->where('code', '5160')->value('id'), 'amount_paisa' => 70000]], 'payments' => [['account_id' => $this->cash(), 'amount_paisa' => 70000]]], (string) $this->user->id);

        $f = KilnCosts::season($this->business, $this->now);
        $this->assertSame($this->ledger($this->now), $f['total']);
        $this->assertSame(5370000, $f['total']);
        $this->assertSame(['coal' => 3800000, 'soil' => 600000, 'truck' => 400000, 'repair' => 70000, 'land' => 500000], array_filter($f['kinds']));
        $this->assertSame([5300000, 70000], [$f['here'], $f['elsewhere']]);
        $this->assertSame($f['total'], array_sum(array_map(array_sum(...), $f['months'])));
        $this->assertSame(['2027-01', '2026-12'], array_keys($f['months']));
        $this->assertSame([(string) $lot->id => 3000000], array_map(array_sum(...), $f['lots']));
        $this->assertSame(671250, $f['ready'], '53,700 taka over 8,000 good bricks');
        $this->assertSame(30000, $f['raw'], 'soil alone over 20,000 raw bricks');
        $this->assertSame(['milli' => 2000, 'paisa' => 3000000, 'uncounted' => 800000, 'lakh' => 25000], $f['coal']);
        $this->assertStringContainsString('15,000', $this->inEnglish(fn () => (string) Costs::counted(Costs::list($this->business, $this->now, 'coal', (string) $lot->id)->sole())));

        // Put right on the common page: the round and the tons stay with it.
        $coal = Costs::list($this->business, $this->now, 'coal', (string) $lot->id)->sole();
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2027-01-10', 'operation_id' => $this->now->operation_id, 'lines' => [['account_id' => $coal->lines->firstWhere('line_kind', 'account')->account_id, 'amount_paisa' => 3000000]], 'payments' => [['account_id' => $this->cash(), 'amount_paisa' => 3000000]]]);
        $new = Vouchers::correct($coal, 'other words', $header, $lines, (string) $this->user->id);
        $this->assertSame($coal->metaValue('brick_cost'), $new->fresh()->metaValue('brick_cost'));
        $this->assertSame(2000, KilnCosts::season($this->business, $this->now)['coal']['milli']);

        // Taken back on the common page: gone here too.
        Vouchers::reverse($owed, 'written twice', (string) $this->user->id);
        $this->assertSame([4970000, $this->ledger($this->now)], [KilnCosts::season($this->business, $this->now)['total'], KilnCosts::season($this->business, $this->now)['total']]);
        $this->assertSame(4, Costs::list($this->business, $this->now)->count());
    }

    public function test_wages_of_the_season_stand_beside_and_money_ahead_does_not(): void
    {
        $this->begin();
        $this->raw($this->now, 20000, ['party_id' => $this->sardar()]);
        $this->cost('soil', 1000);
        $f = KilnCosts::season($this->business, $this->now);
        $this->assertSame([0, 1, 0, 1], [$f['wages']['open'], $f['wages']['unrated'], $f['wages']['reckoned'], $f['raw_unrated']]);
        DB::table('work_entries')->update(['amount_paisa' => 1000000]);
        $f = KilnCosts::season($this->business, $this->now);
        $this->assertSame([1000000, 100000], [$f['wages']['open'], $f['total']], 'not reckoned: beside the total, not in it');
        $this->assertSame(55000, $f['raw'], 'soil and wages for a thousand');
        $this->assertSame(Entries::byOperation($this->business, [(string) $this->now->operation_id])[(string) $this->now->operation_id], $f['wages']);
    }

    public function test_coal_out_of_the_stock_is_a_cost_when_it_is_burnt(): void
    {
        $this->begin();
        $this->raw($this->now, 5000);
        $lot = $this->load($this->now, 5000);
        $coal = $this->coal('ton', 10, 150000);
        $before = $this->net('1200');
        $key = (string) Str::uuid();
        $take = fn (string $qty, string $key) => CoalUses::take($this->business, $this->now, ['day' => '2027-01-12', 'rows' => [['item_id' => (string) $coal->id, 'qty' => $qty, 'unit_id' => (string) $coal->base_unit_id]], 'lot' => (string) $lot->id, 'form_key' => $key], (string) $this->user->id);
        $v = $take('2.5', $key);
        $this->assertTrue($v->is($take('2.5', $key)), 'a form sent twice');
        $this->assertSame([3750000, $before - 3750000], [$this->net('5951'), $this->net('1200')]);
        $f = KilnCosts::season($this->business, $this->now);
        $this->assertSame([3750000, 2500, 3750000, 0], [$f['kinds']['coal'], $f['coal']['milli'], $f['coal']['paisa'], $f['coal']['uncounted']]);
        $this->assertSame([(string) $lot->id], array_keys($f['lots']));

        try {
            $take('100', (string) Str::uuid());
            $this->fail('more than there is');
        } catch (StockException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        $this->assertSame('no_goods', $this->refusal(fn () => CoalUses::take($this->business, $this->now, ['day' => '2027-01-12', 'rows' => [], 'form_key' => (string) Str::uuid()], (string) $this->user->id)));
        Costs::undo($v, 'wrong', (string) $this->user->id);
        $this->assertSame([0, $before], [$this->net('5951'), $this->net('1200')]);
        $this->assertSame(0, KilnCosts::season($this->business, $this->now)['total']);
        $this->assertSame('gone', $this->refusal(fn () => Costs::undo($v, 'wrong', (string) $this->user->id)));
    }

    public function test_refusals(): void
    {
        $this->begin();
        $old = $this->season('2027-28', '2027-11-01');
        $this->raw($this->now, 100);
        $lot = $this->load($this->now, 100);
        $this->assertSame('who', $this->refusal(fn () => $this->cost('coal', 10, ['pay' => 'owed'])));
        $this->assertSame('account', $this->refusal(fn () => $this->cost('coal', 10, ['account_id' => (string) Str::uuid()])));
        $this->assertSame('supplier', $this->refusal(fn () => $this->cost('coal', 10, ['party_id' => (string) Str::uuid()])));
        $this->assertSame('unit', $this->refusal(fn () => $this->cost('coal', 10, ['qty' => '5'])));
        $this->assertSame('lot', $this->refusal(fn () => $this->cost('coal', 10, ['lot' => (string) $lot->id], $old)));
        $this->assertSame(0, Voucher::query()->withoutGlobalScopes()->where('voucher_type', 'expense')->count());
        $this->cost('land', 10, [], $old);
        $this->assertSame('has_work', $this->refusal(fn () => Seasons::cancel($old->fresh(), 'not this year')), 'a cost names it');
        // A bill that comes after the season.
        Seasons::close($this->now, 'rain has come');
        $this->assertTrue($this->cost('coal', 10, [], $this->now->fresh())->isPosted());
        $this->assertSame(1, Party::query()->withoutGlobalScopes()->whereKey(Suppliers::quickAdd($this->business, 'Coal shop')->getKey())->count());
    }

    private function inEnglish(\Closure $do): string
    {
        app()->setLocale('en');

        return $do();
    }
}
