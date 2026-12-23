<?php

namespace App\Modules\LivestockBooks\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M30.02 Buying, selling, home use and gifts: the books, the heads, taking it back. Added by hand (batch 25). */
class TradeTest extends TestCase
{
    use RefreshDatabase;
    use TradeSetup;

    public function test_a_cow_is_bought_in_part_and_sold(): void
    {
        $cow = $this->cow(['got' => 'bought']);
        $seller = $this->party('হাটের রহিম');
        $buy = $this->trade('buy', $cow, ['amount_paisa' => 8000000], ['pay' => 'part', 'paid_paisa' => 5000000, 'party_id' => $seller->id, 'transport_paisa' => 150000]);

        $this->assertSame([8000000, 150000, -5150000, -3000000], [$this->balance('5980', $cow->asset_id), $this->balance('5200', $cow->asset_id), $this->balance('1010'), $this->balance('2010')]);
        $this->assertSame([1, null], [Heads::of($cow)->alive, $buy->lines[0]->livestock_record_id]);
        $this->assertContains('supplier', $seller->fresh()->roleKeys());
        $this->assertStringStartsWith('LB-', $buy->voucher->number);
        $this->assertSame('bought_already', $this->refusal(fn () => $this->trade('buy', $cow, ['amount_paisa' => 100])));

        $sale = $this->trade('sale', $cow, ['qty' => '250', 'amount_paisa' => 12000000], ['pay' => 'now', 'commission_paisa' => 300000, 'transport_paisa' => 200000, 'party_name' => 'কসাই জব্বার']);
        $this->assertSame([-12000000, 300000, 350000], [$this->balance('4985', $cow->asset_id), $this->balance('5290', $cow->asset_id), $this->balance('5200', $cow->asset_id)]);
        $this->assertSame(-5150000 + 12000000 - 300000 - 200000, $this->balance('1010'));
        $this->assertSame([0, 0, Asset::SOLD], [$this->balance('1100'), Heads::of($cow)->alive, $cow->asset->fresh()->status]);
        $this->assertSame('gone', $this->refusal(fn () => $this->trade('sale', $cow, ['amount_paisa' => 100])));

        // Taken back: money, the cow and its place on the list.
        Trades::undo($sale, 'দাম ভুল লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame([0, 1, Asset::ACTIVE, Voucher::REVERSED], [$this->balance('4985'), Heads::of($cow)->alive, $cow->asset->fresh()->status, $sale->voucher->fresh()->status]);
        $this->assertSame('undone', $this->refusal(fn () => Trades::undo($sale, 'আবার বাতিল করি', (string) $this->user->id)));
        $this->assertTrue(AuditLog::query()->where('event', 'agri.livestock.trade.undone')->exists());
    }

    public function test_birds_by_head_and_weight_with_a_due(): void
    {
        $hens = $this->hens(100);
        $buyer = $this->party('পাইকার মনু');
        $sale = $this->trade('sale', $hens, ['heads' => 40, 'qty' => '60.5', 'amount_paisa' => 1200000], ['pay' => 'part', 'paid_paisa' => 500000, 'commission_paisa' => 50000, 'party_id' => $buyer->id]);

        $this->assertSame([60, 40], [Heads::of($hens)->alive, Heads::of($hens)->sold]);
        $this->assertSame([-1200000, 650000, 500000, 50000], [$this->balance('4985', $hens->unit->asset_id, $hens->operation_id), $this->balance('1100'), $this->balance('1010'), $this->balance('5290', null, $hens->operation_id)]);
        $this->assertSame([1200000, 550000, 650000], [(int) $sale->voucher->total_paisa, (int) $sale->voucher->paid_paisa, $sale->voucher->duePaisa()]);
        $this->assertContains('customer', $buyer->fresh()->roleKeys());

        $this->assertSame('party', $this->refusal(fn () => $this->trade('sale', $hens, ['heads' => 1, 'amount_paisa' => 100], ['pay' => 'due'])));
        $this->assertSame('paid', $this->refusal(fn () => $this->trade('sale', $hens, ['heads' => 1, 'amount_paisa' => 100], ['pay' => 'part', 'paid_paisa' => 200])));
        $this->assertSame('commission', $this->refusal(fn () => $this->trade('sale', $hens, ['heads' => 1, 'amount_paisa' => 100], ['commission_paisa' => 200])));
        $this->assertSame('account', $this->refusal(fn () => $this->trade('sale', $hens, ['heads' => 1, 'amount_paisa' => 100], ['payment_account_id' => null])));
        $this->assertSame('heads', $this->refusal(fn () => $this->trade('sale', $hens, ['qty' => '3', 'amount_paisa' => 100])));
        $this->assertSame('amount', $this->refusal(fn () => $this->trade('sale', $hens, ['heads' => 2])));
        $this->assertSame('too_many', $this->refused(fn () => $this->trade('sale', $hens, ['heads' => 61, 'amount_paisa' => 100])));
        $this->assertSame([60, 1], [Heads::of($hens)->alive, Voucher::query()->where('voucher_type', 'livestock_sale')->count()]);
    }

    public function test_heads_counted_at_the_start_are_paid_once_and_new_ones_come_in(): void
    {
        $hens = $this->hens(100, ['why' => 'bought']);
        $this->trade('buy', $hens, ['heads' => 100, 'amount_paisa' => 500000], ['counted' => true]);
        $this->assertSame(100, Heads::of($hens)->alive);
        $this->assertSame('counted_more', $this->refusal(fn () => $this->trade('buy', $hens, ['heads' => 1, 'amount_paisa' => 5000], ['counted' => true])));

        $more = $this->trade('buy', $hens, ['heads' => 50, 'amount_paisa' => 250000]);
        $this->assertSame([150, 750000], [Heads::of($hens)->alive, $this->balance('5980', $hens->unit->asset_id, $hens->operation_id)]);
        // Not to be taken back any more once they are sold.
        $sale = $this->trade('sale', $hens, ['heads' => 120, 'amount_paisa' => 2000000]);
        try {
            Trades::undo($more, 'কেনা হয়নি আসলে', (string) $this->user->id);
            $this->fail('undone');
        } catch (VoucherException $e) {
            $this->assertSame('livestock_heads', $e->codeKey);
        }

        $this->assertSame([false, 750000], [$more->fresh()->isUndone(), $this->balance('5980')]);
        Trades::undo($sale, 'বিক্রি হয়নি', (string) $this->user->id);
        Trades::undo($more, 'কেনা হয়নি আসলে', (string) $this->user->id);
        $this->assertSame([100, 500000], [Heads::of($hens)->alive, $this->balance('5980')]);
        $this->assertSame('buy_heads', $this->refusal(fn () => $this->trade('buy', $hens, ['qty' => '10', 'amount_paisa' => 100], ['what' => 'eggs'])));
    }

    public function test_fish_by_kind_and_kilo_with_the_rest_an_estimate(): void
    {
        $cycle = $this->cycle();
        [$rui, $katla] = $cycle->kinds()->get()->all();
        $this->trade('sale', $cycle, [['kind_id' => $rui->id, 'qty' => '40', 'heads' => 50, 'amount_paisa' => 1000000], ['kind_id' => $katla->id, 'qty' => '12.5', 'amount_paisa' => 400000]]);

        $heads = Heads::of($cycle);
        $this->assertSame([350, true, 250, 100], [$heads->alive, $heads->estimated, $heads->kinds[(string) $rui->id], $heads->kinds[(string) $katla->id]]);
        $this->assertSame(-1400000, $this->balance('4985', $cycle->unit->asset_id, $cycle->operation_id));
        $this->assertSame('fish', $this->refusal(fn () => $this->trade('sale', $cycle, ['kind_id' => $rui->id, 'amount_paisa' => 100])));

        // Fry bought: a new kind is added.
        $this->trade('buy', $cycle, ['kind_name' => 'মৃগেল', 'heads' => 200, 'qty' => '2', 'amount_paisa' => 90000]);
        $this->assertSame([550, 3], [Heads::of($cycle)->alive, $cycle->kinds()->count()]);
    }

    public function test_milk_of_one_cow_and_of_all_shared_by_what_was_written_down(): void
    {
        $one = $this->cow();
        $two = $this->cow(['name' => 'ধলি']);
        $this->trade('sale', $one, ['qty' => '5', 'amount_paisa' => 40000], ['what' => 'milk']);
        $this->assertSame([-40000, 1], [$this->balance('4986', $one->asset_id), Heads::of($one)->alive]);

        $this->record($one, 'milk', ['done_on' => '2026-12-21', 'morning' => 4, 'evening' => 2]);
        $this->record($two, 'milk', ['done_on' => '2026-12-21', 'morning' => 3]);
        $sale = $this->trade('sale', null, ['qty' => '8', 'amount_paisa' => 100001], ['what' => 'milk', 'pay' => 'due', 'party_name' => 'মিষ্টির দোকান']);
        $this->assertSame([-40000 - 66667, -33334, 100001], [$this->balance('4986', $one->asset_id), $this->balance('4986', $two->asset_id), $this->balance('1100')]);
        $this->assertNull($sale->livestock_unit_id);

        // Nothing written down that day: on nobody's name.
        $this->trade('sale', null, ['qty' => '2', 'amount_paisa' => 10000], ['what' => 'milk', 'done_on' => '2026-12-20']);
        $this->assertSame(-40000 - 100001 - 10000, $this->balance('4986'));
        $this->assertSame('unit', $this->refusal(fn () => $this->trade('sale', null, ['heads' => 1, 'amount_paisa' => 100])));
        $this->assertSame('qty', $this->refusal(fn () => $this->trade('sale', $one, ['amount_paisa' => 100], ['what' => 'milk'])));
    }

    public function test_home_use_with_and_without_a_price_and_gifts(): void
    {
        $hens = $this->hens(20);
        $free = $this->trade('home', $hens, ['heads' => 2]);
        $priced = $this->trade('home', $hens, ['heads' => 1, 'amount_paisa' => 45000]);
        $gift = $this->trade('give', $hens, ['heads' => 3, 'amount_paisa' => 99999]);

        $heads = Heads::of($hens);
        $this->assertSame([14, 3, 3], [$heads->alive, $heads->home, $heads->given]);
        $this->assertSame([null, null, 0], [$free->voucher_id, $gift->voucher_id, $gift->total_paisa]);
        $this->assertSame([45000, -45000, 0], [$this->balance('3020'), $this->balance('4985', null, $hens->operation_id), $this->balance('1010')]);
        $this->assertStringStartsWith('LH-', $priced->voucher->number);
        $this->assertSame([0, 0], [$priced->voucher->duePaisa(), $this->balance('1100')]);

        Trades::undo($gift, 'দেওয়া হয়নি', (string) $this->user->id);
        $this->assertSame(17, Heads::of($hens)->alive);
    }

    public function test_medicine_days_need_a_tick_and_a_reason(): void
    {
        $cow = $this->cow();
        $this->record($cow, 'treatment', ['done_on' => '2026-12-20', 'name' => 'নমুনা ঔষধ', 'wait' => ['milk' => 3, 'meat' => 10]]);
        $milk = ['qty' => '3', 'amount_paisa' => 24000];

        $this->assertSame('wait', $this->refusal(fn () => $this->trade('sale', $cow, $milk, ['what' => 'milk'])));
        $this->assertSame('wait', $this->refusal(fn () => $this->trade('sale', null, $milk, ['what' => 'milk'])));
        $this->assertSame('wait', $this->refusal(fn () => $this->trade('home', $cow, ['heads' => 1])));
        $this->assertSame('wait_reason', $this->refusal(fn () => $this->trade('sale', $cow, $milk, ['what' => 'milk', 'wait_ok' => true])));
        $this->assertNull($this->refusal(fn () => $this->trade('sale', $cow, ['qty' => '10', 'amount_paisa' => 5000], ['what' => 'dung'])));

        $trade = $this->trade('sale', $cow, $milk, ['what' => 'milk', 'wait_ok' => true, 'wait_reason' => 'ডাক্তার বলেছেন ঠিক আছে']);
        $this->assertSame('2026-12-23', $trade->wait_until->toDateString());
        $this->clockAt('2026-12-24 12:00');
        $this->assertNull($this->refusal(fn () => $this->trade('sale', $cow, $milk, ['what' => 'milk', 'done_on' => '2026-12-24'])));
    }

    public function test_the_voucher_reversed_from_its_own_page_gives_the_heads_back(): void
    {
        $hens = $this->hens(10);
        $sale = $this->trade('sale', $hens, ['heads' => 10, 'amount_paisa' => 300000]);
        Batches::finish($hens->load('operation'), '2026-12-22', null, (string) $this->user->id);

        // The batch is over: first it has to be opened again.
        try {
            Vouchers::reverse($sale->voucher, 'বিক্রি হয়নি', (string) $this->user->id);
            $this->fail('reversed');
        } catch (VoucherException $e) {
            $this->assertStringNotContainsString('livestock.', $e->getMessage());
        }

        $this->assertSame([Voucher::POSTED, -300000], [$sale->voucher->fresh()->status, $this->balance('4985')]);
        Batches::reopen($hens->fresh(['operation', 'unit']), 'ভুলে শেষ করা হয়েছিল', (string) $this->user->id);
        Vouchers::reverse($sale->voucher->fresh(), 'বিক্রি হয়নি', (string) $this->user->id);
        $this->assertSame([10, true, 'বিক্রি হয়নি', 0], [Heads::of($hens)->alive, $sale->fresh()->isUndone(), $sale->fresh()->undo_reason, $this->balance('4985')]);
    }

    public function test_the_same_form_twice_is_once_and_another_farm_is_not_touched(): void
    {
        $hens = $this->hens(10);
        $key = (string) Str::uuid();
        $first = $this->trade('sale', $hens, ['heads' => 2, 'amount_paisa' => 1000], ['form_key' => $key]);
        $again = $this->trade('sale', $hens, ['heads' => 2, 'amount_paisa' => 1000], ['form_key' => $key]);
        $this->assertTrue($first->is($again));
        $this->assertSame([8, 1], [Heads::of($hens)->alive, LivestockTrade::query()->count()]);

        [, $other] = $this->owner('farm');
        $this->business = $other;
        $this->assertSame('unit', $this->refusal(fn () => $this->trade('sale', $hens, ['heads' => 1, 'amount_paisa' => 1000])));
    }

    /** Batch 26: the kitchen's milk was refused as soon as it was shared over more than 20 animals. */
    public function test_milk_for_the_own_kitchen_is_shared_over_a_big_herd(): void
    {
        foreach (range(1, 21) as $i) {
            $this->record($this->cow(['name' => 'গরু '.$i]), 'milk', ['done_on' => '2026-12-21', 'morning' => 2]);
        }

        $trade = $this->trade('home', null, ['qty' => '3', 'amount_paisa' => 24000], ['what' => 'milk']);

        $lines = DB::table('ledger_lines')->where('business_id', $this->business->id)->where('entry_id', $trade->voucher->journal_entry_id)->whereNotNull('asset_id');
        $this->assertSame([21, 24000], [$lines->count(), (int) $lines->sum('credit')]);
    }
}
