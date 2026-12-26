<?php

namespace App\Modules\FarmerCredits\Tests;

use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\DuesAssist\Support\DuesOrder;
use App\Modules\DuesAssist\Support\DuesPromises;
use App\Modules\FarmerCredits\Models\FarmerBatchSale;
use App\Modules\FarmerCredits\Support\CollectDays;
use App\Modules\FarmerCredits\Support\CreditSales;
use App\Modules\FarmerCredits\Support\FarmerBatches;
use App\Modules\FarmerCredits\Support\FarmerBook;
use App\Modules\FarmerCredits\Support\FarmerException;
use App\Modules\Parties\Support\DuesReminder;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M60.02 A collection day never hides a due and never counts one twice. Added by hand (batch 36). */
class FarmerDuesTest extends TestCase
{
    use FeedShopSetup;
    use RefreshDatabase;

    public function test_batches_and_the_rest_are_always_the_whole_debt(): void
    {
        [$item, $farm] = [$this->goods(), $this->farmer()];
        $one = $this->batch($farm);
        $two = $this->batch($farm, ['name' => 'ব্রয়লার দুই', 'started_on' => '2026-12-05', 'sells_on' => null]);
        $this->give($one, $item, '2');                                  // 6,000
        $this->counterSale($farm, $item, '10');                         // 600 for no batch
        $sale = $this->give($two, $item, '3', '2026-12-06');            // 9,000
        $this->assertSame([15600, 600, ['ব্রয়লার এক' => 6000, 'ব্রয়লার দুই' => 9000]], $this->standing($farm));

        // The oldest goods are paid first.
        $money = $this->money($farm, '6100');
        $this->assertSame([9500, 500, ['ব্রয়লার এক' => 0, 'ব্রয়লার দুই' => 9000]], $this->standing($farm));

        // A bag of the second batch comes back: it lowers that batch and no other.
        $line = SalesBook::lines($sale, 'item')->first();
        SalesService::createReturn($this->business, $sale, ['voucher_date' => '2026-12-10', 'return_reason' => 'এক বস্তা ফেরত দিলেন', 'lines' => [(string) $line->id => ['qty' => '1', 'stock_location_id' => (string) Stores::ensureDefault($this->business)->id]]], (string) $this->user->id);
        $this->assertSame([6500, 500, ['ব্রয়লার এক' => 0, 'ব্রয়লার দুই' => 6000]], $this->standing($farm));
        $of = FarmerBook::farms($this->business, collect([$farm]))[(string) $farm->id]['batches'];
        $this->assertSame([600000, 0, 600000], [$of[0]['goods'], $of[0]['paid'], $of[0]['left']]);

        // The money was written wrongly: everything is open again. Too much money: he is ahead, nothing is open.
        Vouchers::reverse($money, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([12600, 600, ['ব্রয়লার এক' => 6000, 'ব্রয়লার দুই' => 6000]], $this->standing($farm));
        $this->money($farm, '13000');
        $this->assertSame([-400, 0, ['ব্রয়লার এক' => 0, 'ব্রয়লার দুই' => 0]], $this->standing($farm));
        $this->assertSame(0, FarmerBook::days($this->business)['total']);
    }

    public function test_the_list_by_day_holds_each_due_once(): void
    {
        $item = $this->goods();
        $late = $this->farmer('ক');
        $soon = $this->farmer('খ', ['days' => 4]);
        $this->give($this->batch($late, ['sells_on' => '2026-12-10']), $item, '1');              // collect 17 Dec
        $this->give($this->batch($soon, ['name' => 'কাছে']), $item, '1');                          // collect 24 Dec
        $this->give($far = $this->batch($soon, ['name' => 'দূরে', 'collect_on' => '2027-02-01']), $item, '1');
        $this->give($this->batch($soon, ['name' => 'দিন নেই', 'sells_on' => null]), $item, '1');
        $this->counterSale($late, $item, '10');
        $days = FarmerBook::days($this->business);
        $this->assertSame(['late' => 300000, 'week' => 300000, 'later' => 300000, 'none' => 360000], $days['sums']);
        $this->assertSame(1260000, $days['total']);
        $this->assertSame('2027-02-01', $far->collect_on->toDateString());

        // A batch that is done is still on the list when money comes to be owed again.
        $money = $this->money($late, '3600');
        FarmerBatches::close($b = $late->batches()->first()->setRelation('farm', $late), true);
        $this->assertSame(900000, FarmerBook::days($this->business)['total']);
        Vouchers::reverse($money, 'চেক ফেরত এসেছে', (string) $this->user->id);
        $this->assertSame([300000, 1260000], [FarmerBook::days($this->business)['sums']['late'], FarmerBook::days($this->business)['total']]);
        $this->expectExceptionObject(new FarmerException('still_owed'));
        FarmerBatches::close($b, true);
    }

    public function test_the_day_follows_the_sale_and_every_change_is_kept(): void
    {
        $farm = $this->farmer('রহিম', ['days' => 10]);
        $batch = $this->batch($farm);
        $this->assertSame('2026-12-30', $batch->collect_on->toDateString());
        FarmerBatches::move($batch, '2027-01-05', null, 'বাজার খারাপ', null);
        FarmerBatches::move($batch, null, '2027-01-20', 'আরও পরে', null);
        $this->assertSame(['2027-01-05', '2027-01-20', 2], [$batch->sells_on->toDateString(), $batch->collect_on->toDateString(), $batch->days()->where('why', 'moved')->count()]);
        $this->clockAt('2027-01-08 12:00');
        FarmerBatches::sold($batch, '2027-01-07', null, null);
        $this->assertSame(['2027-01-07', '2027-01-17'], [$batch->sold_on->toDateString(), $batch->collect_on->toDateString()]);
        $this->assertSame(['2026-12-30', '2027-01-15', '2027-01-20'], $batch->days->pluck('old_on')->map->toDateString()->all());

        try {
            FarmerBatches::sold($batch, '2027-01-08', null, null);
            $this->fail();
        } catch (FarmerException $e) {
            $this->assertSame('sold_already', $e->reason);
        }
    }

    public function test_goods_on_credit_through_the_common_sale(): void
    {
        [$item, $farm] = [$this->goods(), $this->farmer()];
        $batch = $this->batch($farm);
        $key = (string) Str::uuid();
        $url = route('panel.farmer_credits.give.store', $farm->party_id);
        $this->get(route('panel.farmer_credits.give', $farm->party_id))->assertOk()->assertSee('ব্রয়লার গ্রোয়ার');
        $form = ['form_key' => $key, 'batch_id' => $batch->id, 'done_on' => '২০২৬-১২-২০', 'lines' => [['what' => $item->id.':'.$item->pack_unit_id, 'qty' => '২', 'rate' => ''], ['what' => $item->id.':'.$item->base_unit_id, 'qty' => '১০', 'rate' => '৬৫'], ['what' => '', 'qty' => '', 'rate' => '']], 'paid' => '৬৫০', 'carriage' => '২০০', 'payment_account_id' => $this->cash()];
        $this->post($url, $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.farmer_credits.show', $farm->party_id));
        $this->post($url, $form)->assertSessionHasNoErrors();
        $sale = Voucher::query()->where('voucher_type', 'sale')->sole();
        // 2 bags of ৳3,000 and 10 kg of ৳65; the carriage is the shop's own cost and never the farmer's debt.
        $this->assertSame([665000, 65000, 600000, 600000], [(int) $sale->total_paisa, (int) $sale->paid_paisa, (int) $sale->due_paisa, SalesBook::receivable($this->business->id, $farm->party_id)]);
        $this->assertSame(1, FarmerBatchSale::query()->count());
        $this->assertSame(1890.0, (float) DB::table('stock_balances')->where('item_id', $item->id)->sum('qty_base'));

        $this->post($url, ['form_key' => (string) Str::uuid(), 'batch_id' => $batch->id, 'done_on' => '2026-12-20', 'lines' => []])->assertSessionHasErrors('lines');
        $this->post($url, ['form_key' => (string) Str::uuid(), 'lines' => [['what' => 'x', 'qty' => '1']]] + $form)->assertSessionHasErrors('lines.0.what');
        $this->post($url, ['form_key' => (string) Str::uuid(), 'batch_id' => (string) Str::uuid()] + $form)->assertSessionHasErrors('batch_id');
        // More than there is in the store.
        $this->post($url, ['form_key' => (string) Str::uuid(), 'lines' => [['what' => $item->id.':'.$item->pack_unit_id, 'qty' => '500']]] + $form)->assertSessionHas('error');
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'sale')->count());

        // Taken back on the common page: it drops out of the batch by itself.
        Vouchers::reverse($sale, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([0, 0, ['ব্রয়লার এক' => 0]], $this->standing($farm));
        $this->get(route('panel.farmer_credits.show', $farm->party_id))->assertOk()->assertSee(__('farmer_credits.nothing_yet'));
    }

    public function test_the_credit_limit_holds_here_too(): void
    {
        [$item, $farm] = [$this->goods(), $this->farmer()];
        $farm->party->forceFill(['credit_limit_paisa' => 500000])->save();
        $batch = $this->batch($farm);

        try {
            $this->give($batch, $item, '2');
            $this->fail();
        } catch (SalesException $e) {
            $this->assertSame('override_reason', $e->field);
        }

        $this->assertSame(600000, (int) $this->give($batch, $item, '2', '2026-12-01', ['override_reason' => 'পুরোনো খামারি'])->due_paisa);
    }

    public function test_a_sale_of_the_counter_goes_to_one_batch_only(): void
    {
        [$item, $farm] = [$this->goods(), $this->farmer()];
        [$one, $two] = [$this->batch($farm), $this->batch($farm, ['name' => 'দুই'])];
        $sale = $this->counterSale($farm, $item, '100');
        $other = $this->counterSale($this->farmer('করিম'), $item, '10');
        $this->post(route('panel.farmer_credits.batches.tie', $one), ['sales' => [$sale->id]])->assertSessionHasNoErrors();
        $this->post(route('panel.farmer_credits.batches.tie', $two), ['sales' => [$sale->id]])->assertSessionHasErrors('sales');
        $this->post(route('panel.farmer_credits.batches.tie', $two), ['sales' => [$other->id]])->assertSessionHasErrors('sales');
        $this->assertSame([6000, 0, ['দুই' => 0, 'ব্রয়লার এক' => 6000]], $this->standing($farm));
        $this->delete(route('panel.farmer_credits.batches.untie', [$one, $sale->id]))->assertSessionHasNoErrors();
        $this->assertSame([6000, 6000, ['দুই' => 0, 'ব্রয়লার এক' => 0]], $this->standing($farm));
        $this->assertCount(1, CreditSales::untied($this->business, $farm));
    }

    public function test_the_common_list_waits_for_the_day_and_copies_nothing(): void
    {
        [$item, $farm] = [$this->goods(), $this->farmer()];
        $batch = $this->batch($farm);
        $this->give($batch, $item, '1');
        $where = function () use ($farm) {
            $list = DuesOrder::list($this->business);

            foreach (['now', 'wait'] as $part) {
                if (($row = collect($list[$part])->firstWhere('party_id', $farm->party_id)) !== null) {
                    return [$part, $row['promise_state'], $row['due']];
                }
            }

            return null;
        };
        // Collect on 27 December: he waits, and what he owes is still in the sum.
        $this->assertSame(['wait', 'ahead', 300000], $where());
        $this->assertSame(300000, DuesOrder::list($this->business)['totals']['due']);
        $this->assertSame(0, DB::table('dues_promises')->count());
        // Nor does the monthly SMS go to him before his day.
        $farm->party->forceFill(['mobile' => '+8801712345678'])->save();
        $sms = fn () => count(DuesReminder::candidates($this->business, [(string) $farm->party_id => ['due' => 300000, 'oldest' => '2026-12-01']], ['min_amount' => 0, 'repeat_days' => 7, 'mode' => 'all', 'min_age_days' => 0], now('Asia/Dhaka')));
        $this->assertSame(0, $sms());
        $this->get(route('panel.dues_first.show', $farm->party_id))->assertOk()->assertSee('খামারির ব্যাচ বিক্রির পরে');

        // Something is owed that is for no batch: the day does not cover it.
        $sale = $this->counterSale($farm, $item, '10');
        $this->assertSame(['now', null, 360000], $where());
        $this->assertSame(1, $sms());
        CreditSales::tie($this->business, $batch, [$sale->id], null);
        $this->assertSame('wait', $where()[0]);

        // A promise of his own counts; once it is broken, a newer day of the batch counts.
        $this->clockAt('2026-12-22 13:00');
        DuesPromises::set($this->business, $farm->party, '2026-12-24', null, null, null);
        $this->clockAt('2026-12-26 12:00');
        $this->assertSame(['now', 'broken', 360000], $where());
        FarmerBatches::move($batch, '2027-01-03', null, 'পরে বেচবেন', null);
        $this->assertSame(['wait', 'ahead', 360000], $where());

        // The day is over: he is on the list again.
        $this->clockAt('2027-01-11 12:00');
        $this->assertSame(['now', 'broken', 360000], $where());
    }

    public function test_a_promise_that_was_kept_does_not_bring_him_forward_before_his_day(): void
    {
        [$item, $farm] = [$this->goods(), $this->farmer()];
        $this->give($this->batch($farm), $item, '1');
        DuesPromises::set($this->business, $farm->party, '2026-12-23', 50000, null, null);
        $this->money($farm, '500', '2026-12-22');
        $list = DuesOrder::list($this->business);
        // ৳500 as he said; the rest is for a batch he sells later: collect on 27 December.
        $this->assertSame([[], [250000], ['ahead']], [$list['now'], array_column($list['wait'], 'due'), array_column($list['wait'], 'promise_state')]);
    }

    public function test_a_shop_that_put_the_module_off_reminds_as_before(): void
    {
        [$item, $farm] = [$this->goods(), $this->farmer()];
        $this->give($this->batch($farm), $item, '1');
        $this->assertCount(1, CollectDays::ahead($this->business, '2026-12-22'));
        BusinessModule::query()->where('business_id', $this->business->id)->where('module', 'M60')->update(['enabled' => false]);
        ModuleSwitch::flush();
        $this->assertSame([], CollectDays::ahead($this->business, '2026-12-22'));
        $this->assertCount(1, DuesOrder::list($this->business)['now']);
    }

    public function test_one_notice_in_the_morning_of_the_day(): void
    {
        $item = $this->goods();
        [$a, $b] = [$this->farmer('ক'), $this->farmer('খ')];
        $this->give($this->batch($a), $item, '1');
        $this->give($this->batch($b), $item, '1');
        $this->batch($this->farmer('গ'));
        $this->assertSame(0, CollectDays::run());
        $this->clockAt('2026-12-27 08:10');
        $this->assertSame(1, CollectDays::run());
        CollectDays::run();
        $told = DB::table('notifications')->where('type', 'feed_shop.collect')->where('channel', 'in_app')->get();
        $this->assertCount(1, $told);
        $said = $told[0]->title.' '.$told[0]->body.' '.$told[0]->payload;
        $this->assertStringContainsString('২ জন', $said);
        $this->assertStringNotContainsString('000', $said);
    }
}
