<?php

namespace App\Modules\PoultryProfit\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Batches;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Books;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\PoultryEggs\Database\Seeders\PoultrySalesDemo;
use App\Modules\PoultryEggs\Support\EggStore;
use App\Modules\PoultryEggs\Tests\PoultrySetup;
use App\Modules\PoultryProfit\Support\Apart;
use App\Modules\PoultryProfit\Support\CostShares;
use App\Modules\PoultryProfit\Support\FlockResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M57.05 Cost and profit of flocks. Added by hand (batch 35). */
class PoultryProfitTest extends TestCase
{
    use PoultrySetup;
    use RefreshDatabase;

    private const DAY = '2026-12-22';

    public function test_a_broiler_flock_from_the_chicks_to_the_sale(): void
    {
        $flock = $this->broiler();
        $r = FlockResult::of($this->business, $flock);
        // Chicks 5,000 + feed 9,000 + medicine 500 + wages 1,000 = 15,500; nothing sold yet.
        $this->assertSame(['bought' => 500000, 'feed' => 900000, 'care' => 50000, 'other' => 100000, 'cost' => 1550000, 'income' => 0], array_intersect_key($r['money'], array_flip(['bought', 'feed', 'care', 'other', 'cost', 'income'])));
        $this->assertSame([true, 22, 95, 5.0, 150.0, 3.0], [$r['running'], $r['days'], $r['heads']->alive, $r['dead_pct'], $r['feed']['kg'], $r['feed']['bags']]);
        // 95 birds of 1.5 kg: 142.5 kg; 142.5 - 4 kg of chicks grown with 150 kg feed.
        $this->assertSame([142.5, 10877], [$r['live']['kg'], $r['live']['paisa']]);
        $this->assertStringStartsWith('১.০৮', (string) $r['fcr']);
        $this->assertSame(['kg' => 142.5, 'sale' => 2280000, 'left' => 730000], FlockResult::ifSold($r, 16000, null));
        $this->assertSame(1520000 - 1550000, FlockResult::ifSold($r, 16000, 1.0)['left']);

        $this->get(route('panel.poultry_profit.show', $flock))->assertOk()->assertSee('৳১৫,৫০০.০০')->assertSee('এখন পর্যন্ত খরচ বেশি')->assertSee('১৫০ কেজি (৩ বস্তা)')->assertSee('৫টি (১০০টায় ৫)')->assertSee('ব্যাচ চলছে');
        $before = DB::table('vouchers')->count();
        $this->get(route('panel.poultry_profit.show', ['batch' => $flock->id, 'price' => '১৬০']))->assertOk()->assertSee('৳২২,৮০০.০০')->assertSee('থাকবে ৳৭,৩০০.০০')->assertSee('কেজিতে লাগবে ৳১০৮.৭৮');
        $this->get(route('panel.poultry_profit.show', ['batch' => $flock->id, 'price' => 'abc', 'weight' => ['x']]))->assertOk();
        $this->assertSame($before, DB::table('vouchers')->count());

        $this->trade('sale', $flock, ['heads' => 95, 'qty' => '150', 'amount_paisa' => 2400000], ['done_on' => self::DAY]);
        $this->trade('sale', $flock, ['qty' => '10', 'unit' => 'bag', 'amount_paisa' => 60000], ['done_on' => self::DAY, 'what' => 'dung']);
        Batches::finish($flock->fresh(['operation', 'unit.asset']), self::DAY, null, (string) $this->user->id);
        $r = FlockResult::of($this->business, $flock->fresh(['operation', 'unit.asset', 'flock']));
        $this->assertSame([false, 910000, 9100, 41364], [$r['running'], $r['profit'], $r['per_bird'], $r['per_day']]);
        $this->assertSame([['birds' => 2400000, 'eggs' => 0, 'litter' => 60000, 'rest' => 0], 1.58, 16000, 10333], [$r['parts'], $r['birds']['avg_kg'], $r['birds']['avg_price'], $r['live']['paisa']]);
        $this->get(route('panel.poultry_profit.show', $flock))->assertOk()->assertSee('৳৯,১০০.০০')->assertSee('১.৫৮ কেজি')->assertSee('কেজি ৳১৬০.০০')->assertDontSee('এখন বিক্রি করলে');
    }

    /** BN-62: a bill of the feed, the medicine or the doctor that comes after the last bird (batch 51). */
    public function test_a_bill_after_the_flock_is_over_is_its_cost(): void
    {
        $flock = $this->broiler();
        $this->trade('sale', $flock, ['heads' => 95, 'qty' => '150', 'amount_paisa' => 2400000], ['done_on' => self::DAY]);
        Batches::finish($flock->fresh(['operation', 'unit.asset']), self::DAY, null, (string) $this->user->id);
        $flock = $flock->fresh(['operation', 'unit.asset', 'flock']);
        $was = FlockResult::of($this->business, $flock)['money'];

        $this->get(route('panel.poultry_flocks.show', $flock))->assertOk()->assertSee('পরে আসা বিল লিখুন');
        $this->get(route('panel.livestock.batches.show', $flock))->assertOk()->assertSee('পরে আসা বিল লিখুন');
        $this->get(route('panel.expenses.create', ['operation' => $flock->operation_id]))->assertOk()->assertSee('value="'.$flock->operation_id.'" selected', false);
        $form = fn (string $type, string $code) => ['voucher_date' => self::DAY, 'operation_id' => (string) $flock->operation_id, 'lines' => [['account_id' => (string) Account::query()->where('code', $code)->value('id'), 'amount' => '৩৫০']], 'payments' => [['account_id' => (string) Account::query()->where('code', '1010')->value('id'), 'amount' => '৩৫০']], 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.expenses.store'), $form('expense', '5982'))->assertSessionHasNoErrors();
        // An income never: the birds are gone.
        $income = (string) Account::query()->pickable()->headings('income')->value('code');
        $this->post(route('panel.incomes.store'), $form('income', $income))->assertSessionHasErrors();
        $money = FlockResult::of($this->business, $flock)['money'];
        $this->assertSame([$was['care'] + 35000, $was['cost'] + 35000], [$money['care'], $money['cost']]);

        // Feed that was forgotten: on one of its days, not out of the stock.
        $this->get(route('panel.livestock.records.create', ['of' => 'b-'.$flock->id, 'kind' => 'feed']))->assertOk()->assertSee('ব্যাচ শেষ')->assertDontSee('value="stock"', false);
        $feed = ['of' => 'b-'.$flock->id, 'kind' => 'feed', 'qty' => '৫০', 'unit' => 'kg', 'source' => 'none', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.livestock.records.store'), ['done_on' => '2026-12-23'] + $feed)->assertSessionHasErrors();
        $this->post(route('panel.livestock.records.store'), ['done_on' => '2026-12-20'] + $feed)->assertSessionHasNoErrors();
        $this->assertSame(200.0, FlockResult::of($this->business, $flock)['feed']['kg']);
        // Bought feed that was forgotten is a cost, and a slip is taken back with its money.
        $cash = $this->cashNow();
        $this->post(route('panel.livestock.records.store'), ['done_on' => '2026-12-20', 'source' => 'bought', 'cost' => '২৫০০', 'pay' => 'now', 'payment_account_id' => (string) Account::query()->where('code', '1010')->value('id'), 'form_key' => (string) Str::uuid()] + $feed)->assertSessionHasNoErrors();
        $this->assertSame([$money['cost'] + 250000, $cash - 250000], [FlockResult::of($this->business, $flock)['money']['cost'], $this->cashNow()]);
        \App\Modules\Livestock\Support\Records::cancel(\App\Modules\Livestock\Models\LivestockRecord::query()->where('livestock_batch_id', $flock->id)->whereNotNull('voucher_id')->latest('created_at')->latest('id')->firstOrFail(), 'ভুল করে লেখা', (string) $this->user->id);
        $this->assertSame([$money['cost'], $cash], [FlockResult::of($this->business, $flock)['money']['cost'], $this->cashNow()]);
        $this->post(route('panel.livestock.records.store'), ['done_on' => '2026-12-20', 'kind' => 'eggs', 'qty' => '5', 'form_key' => (string) Str::uuid()] + $feed)->assertSessionHasErrors();
    }

    public function test_a_few_birds_eaten_without_a_weight_do_not_hide_the_cost_of_a_kilo(): void
    {
        $flock = $this->broiler();
        $this->trade('sale', $flock, ['heads' => 90, 'qty' => '144', 'amount_paisa' => 2304000], ['done_on' => self::DAY]);
        $this->trade('home', $flock, ['heads' => 5], ['done_on' => self::DAY]);
        Batches::finish($flock->fresh(['operation', 'unit.asset']), self::DAY, null, (string) $this->user->id);
        $r = FlockResult::of($this->business, $flock->fresh(['operation', 'unit.asset', 'flock']));
        // 144 kg sold + 5 x 1.6 kg eaten = 152 kg; 148 kg grown with 150 kg of feed; 15,500 taka.
        $this->assertSame([152.0, 10197, null], [$r['live']['kg'], $r['live']['paisa'], $r['live']['need']]);
        $this->assertStringStartsWith('১.০১', (string) $r['fcr']);
        $this->assertNull($r['live']['feed']);
        $this->get(route('panel.poultry_profit.show', $flock))->assertOk()->assertSee('খাওয়া বা দেওয়া ৫টির ওজন লেখা নেই, তাই সেগুলো গড়ে ১.৬ কেজি করে ধরা হয়েছে।')->assertDontSee('কিছু বিক্রিতে ওজন লেখা নেই');
    }

    public function test_a_flock_whose_chicks_were_never_weighed_still_shows_feed_for_a_kilo_of_bird(): void
    {
        $flock = $this->flock('broiler', 100);
        $this->record($flock, 'feed', ['qty' => 300, 'unit' => 'kg', 'name' => 'ফিড']);
        $this->trade('sale', $flock, ['heads' => 100, 'qty' => '200', 'amount_paisa' => 3000000], ['done_on' => self::DAY]);
        $this->assertNull(FlockResult::of($this->business, $flock->fresh(['operation', 'unit.asset', 'flock']))['live']['feed']);
        Batches::finish($flock->fresh(['operation', 'unit.asset']), self::DAY, null, (string) $this->user->id);
        $r = FlockResult::of($this->business, $flock->fresh(['operation', 'unit.asset', 'flock']));
        $this->assertSame([null, 1.5], [$r['fcr'], $r['live']['feed']]);
        $this->get(route('panel.poultry_profit.show', $flock))->assertOk()->assertSee('এক কেজি মুরগিতে খাবার')->assertSee('১.৫ কেজি')->assertDontSee('প্রথম দিকের একটা ওজন লিখুন');
    }

    public function test_what_is_missing_is_said_and_not_filled_in(): void
    {
        $flock = $this->flock('broiler', 100);
        $this->record($flock, 'feed', ['qty' => 2, 'unit' => 'bag', 'name' => 'ফিড']);
        $r = FlockResult::of($this->business, $flock);
        $this->assertSame([0.0, true, null, null, null, 'now'], [$r['feed']['kg'], $r['feed']['unknown'], $r['fcr'], $r['live']['paisa'], $r['birds']['avg_kg'], $r['live']['need']]);
        $this->assertNull(FlockResult::ifSold($r, 16000, null));
        $this->get(route('panel.poultry_profit.show', ['batch' => $flock->id, 'price' => '160']))->assertOk()->assertSee('বাচ্চার দাম লেখা নেই')->assertSee('খাবারের পরিমাণ লেখা আছে, দাম লেখা নেই')->assertSee('গড় ওজন লিখলে হিসাব দেখা যাবে');
        $this->get(route('panel.poultry_profit.show', ['batch' => $flock->id, 'price' => '160', 'weight' => '2']))->assertOk()->assertSee('৳৩২,০০০.০০');
    }

    public function test_layers_cost_of_an_egg(): void
    {
        $layer = $this->flock('layer', 100);
        $this->eggs($layer, '2026-12-21', 80);
        $this->eggs($layer, self::DAY, 68, null, 2);
        $this->record($layer, 'feed', ['qty' => 20, 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => 111000, 'payment_account_id' => $this->account('1010')]);
        $this->trade('sale', $layer, ['qty' => '100', 'amount_paisa' => 100000], ['what' => 'eggs', 'done_on' => self::DAY]);
        $r = FlockResult::of($this->business, $layer);
        $this->assertSame(['good' => 148, 'broken' => 2, 'share' => 75.0, 'cost' => 750], $r['eggs']);
        $this->assertSame([100000, null, -11000], [$r['parts']['eggs'], $r['live']['paisa'], $r['profit']]);
        $this->get(route('panel.poultry_profit.show', $layer))->assertOk()->assertSee('৳৭.৫০')->assertSee('১০০ মুরগিতে ডিম');
    }

    public function test_flocks_and_what_stands_apart_are_what_the_books_say(): void
    {
        $flock = $this->broiler();
        $layer = $this->flock('layer', 100);
        $this->trade('sale', $layer, ['heads' => 5, 'amount_paisa' => 150000], ['commission_paisa' => 5000, 'transport_paisa' => 3000]);
        // Eggs nobody wrote down, carriage and the current bill name no flock.
        $this->trade('sale', null, ['qty' => '50', 'amount_paisa' => 50000], ['what' => 'eggs', 'transport_paisa' => 2000]);
        $this->expense('5140', 70000);

        $apart = Apart::of($this->business, null, self::DAY);
        $flocks = [FlockResult::of($this->business, $flock)['money'], FlockResult::of($this->business, $layer)['money']];
        $books = fn (string $type) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', $type)->selectRaw('sum(l.debit - l.credit)::bigint as n')->value('n');
        $this->assertSame([72000, 50000], [$apart['cost'], $apart['income']]);
        $this->assertSame([$books('expense'), -$books('income')], [array_sum(array_column($flocks, 'cost')) + $apart['cost'], array_sum(array_column($flocks, 'income')) + $apart['income']]);
        $rows = Books::rows($this->business, null, self::DAY);
        $this->assertSame([$rows['b-'.$flock->id]->money, $rows['b-'.$layer->id]->money], $flocks);

        $this->get(route('panel.poultry_profit.index'))->assertOk()->assertSee('ব্রয়লার ডিসেম্বর')->assertSee('লেয়ার শীত')->assertSee('কোনো ব্যাচের নামে নয়')->assertSee('৳৭২০.০০');
        $this->get(route('panel.poultry_profit.index', ['export' => 'pdf']))->assertOk()->assertSee('ব্রয়লার ডিসেম্বর')->assertSee('১৫,৫০০');
        $this->assertStringContainsString('লেয়ার শীত', (string) $this->get(route('panel.poultry_profit.index', ['export' => 'csv']))->assertOk()->getContent());
        $this->get(route('panel.poultry_profit.show', ['batch' => $flock->id, 'export' => 'xlsx']))->assertOk();
    }

    public function test_one_bill_shared_by_birds_and_days(): void
    {
        $a = $this->flock('broiler', 100, ['starts_on' => '2026-12-01']);
        $b = $this->flock('layer', 300, ['starts_on' => '2026-12-11']);
        $gone = $this->flock('broiler', 100, ['name' => '৪ নং শেড', 'title' => 'আগের ব্যাচ', 'starts_on' => '2026-12-01']);
        $this->trade('sale', $gone, ['heads' => 100, 'amount_paisa' => 100], ['done_on' => '2026-12-10']);
        Batches::finish($gone, '2026-12-10', null, (string) $this->user->id);

        // 1 to 20 December: 2,000 + 3,000 + 1,000 bird days; ৳1,000.01 to the paisa.
        $shares = CostShares::of($this->business, '2026-12-01', '2026-12-20', 100001);
        $this->assertSame([[3000, 50000], [2000, 33334], [1000, 16667]], collect($shares)->sortByDesc('bird_days')->map(fn (array $s) => [$s['bird_days'], $s['paisa']])->values()->all());
        $this->assertSame(100001, array_sum(array_column($shares, 'paisa')));

        $query = ['account_id' => $this->account('5140'), 'amount' => '১,০০০.০১', 'from' => '2026-12-01', 'to' => '2026-12-20'];
        $this->get(route('panel.poultry_profit.share', $query))->assertOk()->assertSee('৳৫০০.০০')->assertSee('শেষ হওয়া ব্যাচ: ৪ নং শেড: আগের ব্যাচ')->assertSee('৩০০০ মুরগি-দিন');
        $form = $query + ['form_key' => (string) Str::uuid(), 'done_on' => self::DAY, 'payment_account_id' => $this->account('1010')];
        $this->post(route('panel.poultry_profit.share.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.expenses.show', $voucher = Voucher::query()->where('voucher_type', 'expense')->sole()));
        $this->post(route('panel.poultry_profit.share.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'expense')->count());
        $money = UnitMoney::of($this->business, null, self::DAY);
        $this->assertSame([33334, 50000, false, 16667], [$money['b-'.$a->id]['other'], $money['b-'.$b->id]['other'], ($money['b-'.$gone->id]['cost'] ?? 0) > 0, Apart::of($this->business, null, self::DAY)['cost']]);
        $this->get(route('panel.expenses.show', $voucher))->assertOk();

        $this->post(route('panel.poultry_profit.share.store'), ['form_key' => (string) Str::uuid(), 'from' => '2025-01-01', 'to' => '2025-01-31'] + $form)->assertSessionHasErrors('from');
        $this->post(route('panel.poultry_profit.share.store'), ['form_key' => (string) Str::uuid(), 'from' => '2025-01-01', 'to' => '2026-12-01'] + $form)->assertSessionHasErrors('to');
        $this->get(route('panel.poultry_profit.share', ['amount' => ['1'], 'from' => 'x']))->assertOk();
    }

    public function test_rights_other_farms_and_english(): void
    {
        $flock = $this->broiler();
        $this->flock('layer', 100);
        $pages = [route('panel.poultry_profit.index'), route('panel.poultry_profit.show', $flock), route('panel.poultry_profit.share', ['amount' => '100', 'from' => '2026-12-02', 'to' => '2026-12-10'])];
        $this->english([...$pages, route('panel.poultry_profit.show', ['batch' => $flock->id, 'price' => '100']), route('panel.poultry_profit.show', ['batch' => $flock->id, 'price' => '1000'])]);
        $this->withSession(['locale' => 'bn']);

        $farm = $this->business;
        $this->signInStaff($farm, 'data_entry');
        foreach ($pages as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertStringNotContainsString('৳', (string) view('poultry_profit::partials.flock', ['batch' => $flock])->render());

        [$this->user, $this->business] = $this->owner('poultry');
        $this->livestockOn($this->business);
        $this->get(route('panel.poultry_profit.index'))->assertOk()->assertDontSee('ব্রয়লার ডিসেম্বর');
        $this->get(route('panel.poultry_profit.show', $flock))->assertNotFound();
    }

    public function test_the_demo_comes_once_and_every_page_of_it_opens(): void
    {
        $this->flock('layer', 500);
        PoultrySalesDemo::fill($this->business, (string) $this->user->id);
        $n = [LivestockTrade::query()->count(), LivestockRecord::query()->where('kind', 'eggs')->count()];
        PoultrySalesDemo::fill($this->business, (string) $this->user->id);
        $this->assertSame([8, 40], $n);
        $this->assertSame($n, [LivestockTrade::query()->count(), LivestockRecord::query()->where('kind', 'eggs')->count()]);
        $this->assertGreaterThanOrEqual(0, EggStore::hand($this->business)['left']);

        foreach (['panel.poultry_eggs.index', 'panel.poultry_eggs.days', 'panel.poultry_sales.index', 'panel.poultry_profit.index'] as $page) {
            $this->get(route($page))->assertOk();
        }

        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertTrue($sets->has('poultry_sales') && $sets->has('poultry_egg_moves'));
    }

    /** 100 chicks of 40 g for ৳5,000, 5 died, 150 kg feed for ৳9,000, medicine ৳500, wages ৳1,000, weighed at 1.5 kg. */
    private function broiler(): LivestockBatch
    {
        $flock = $this->flock('broiler', 100);
        $cash = ['source' => 'bought', 'payment_account_id' => $this->account('1010')];
        $this->trade('buy', $flock, ['heads' => 100, 'qty' => '4', 'amount_paisa' => 500000], ['counted' => true, 'done_on' => '2026-12-01']);
        $this->record($flock, 'death', ['heads' => 5, 'done_on' => '2026-12-10']);
        $this->record($flock, 'feed', ['qty' => 150, 'unit' => 'kg', 'cost_paisa' => 900000] + $cash);
        $this->record($flock, 'vaccine', ['name' => 'নমুনা টিকা', 'cost_paisa' => 50000] + $cash);
        $this->record($flock, 'weight', ['qty' => '1.5', 'sample' => 10, 'done_on' => self::DAY]);
        $this->expense('5140', 100000, $flock);

        return $flock;
    }

    private function expense(string $code, int $paisa, ?LivestockBatch $flock = null): void
    {
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-21', 'operation_id' => $flock?->operation_id, 'lines' => [['account_id' => $this->account($code), 'amount_paisa' => $paisa]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => $paisa]]], (string) $this->user->id);
    }

    private function cashNow(): int
    {
        return (int) \Illuminate\Support\Facades\DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', '1010')->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
    }
}
