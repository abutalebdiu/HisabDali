<?php

namespace App\Modules\FishDaily\Tests;

use App\Models\Voucher;
use App\Modules\FishDaily\Support\BeforeFish;
use App\Modules\FishDaily\Support\FishBook;
use App\Modules\FishDaily\Support\PondCosts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85.03 Costs and work written after a cycle is over: they find their cycle, and the cycle stays closed. Added by hand (batch 48). */
class FishLateCostTest extends TestCase
{
    use FishDailySetup;
    use RefreshDatabase;

    /** A cycle from 1 to 15 December; today is the 22nd. */
    private function over(string $title = 'শীতের চক্র'): LivestockBatch
    {
        $batch = $this->fish('বড় পুকুর', 20, ['starts_on' => '2026-12-01', 'title' => $title]);
        Batches::finish($batch, '2026-12-15', 'সব ধরা হয়েছে', (string) $this->user->id);

        return $batch->refresh();
    }

    /** @param array<string, mixed> $data */
    private function cost(LivestockBatch $of, array $data = []): Voucher
    {
        return PondCosts::write($this->business, $data + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-10', 'kind' => 'power', 'cost_paisa' => 70000, 'ponds' => [(string) $of->livestock_unit_id], 'pay' => 'now', 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
    }

    public function test_a_cost_dated_within_a_cycle_that_is_over_goes_on_that_cycle(): void
    {
        $batch = $this->over();
        $this->cost($batch);
        $money = UnitMoney::of($this->business, null, $this->today);
        $this->assertSame(70000, $money['b-'.$batch->id]['cost'] ?? 0);
        $this->assertArrayNotHasKey('u-'.$batch->livestock_unit_id, $money);
        $this->assertFalse($batch->runsNow());
    }

    public function test_a_later_bill_is_said_to_be_for_the_cycle_and_the_cycle_stays_closed(): void
    {
        $batch = $this->over();
        $heads = Heads::of($batch);
        $form = fn (array $data) => $this->from(route('panel.fish_daily.costs.create'))->post(route('panel.fish_daily.costs.store'), $data + ['form_key' => (string) Str::uuid(), 'done_on' => $this->today, 'kind' => 'power', 'cost' => '৯০০', 'ponds' => [(string) $batch->livestock_unit_id], 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $this->get(route('panel.fish_daily.costs.create'))->assertOk()->assertSee('এই খরচ কোন চক্রের?')->assertSee('শীতের চক্র');
        $form(['of_cycle' => (string) $batch->id])->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $s) => str_contains($s, 'শীতের চক্র'));
        // Not said: it stands on the pond, and the page of the pond asks.
        $form(['cost' => '৪০০', 'words' => 'পাম্প'])->assertSessionHasNoErrors();
        $form(['of_cycle' => (string) Str::uuid()])->assertSessionHasErrors('of_cycle');
        $form(['of_cycle' => 'something'])->assertSessionHasErrors('of_cycle');

        $money = UnitMoney::of($this->business, null, $this->today);
        // 900 + 400 on the pond, nothing on the operation of the cycle.
        $this->assertSame([130000, null], [$money['u-'.$batch->livestock_unit_id]['cost'], $money['b-'.$batch->id]['cost'] ?? null]);
        $this->assertSame([90000], BeforeFish::of($batch)['costs']->pluck('paisa')->all());
        $this->assertSame([90000, 0], [FishBook::of($this->business, '2026-12-01', $this->today, $batch)['sum']['money']['other'], $batch->fresh()->runsNow() ? 1 : 0]);
        $this->assertSame([$heads->alive, '2026-12-15'], [Heads::of($batch)->alive, $batch->fresh()->operation->ends_on->toDateString()]);

        $page = route('panel.fish_ponds.show', $batch->livestock_unit_id);
        $this->get($page)->assertOk()->assertSee('এই খরচ কোন চক্রের?')->assertSee('পাম্প')->assertSee('এই চক্রের সাথে জোড়া আছে');
        $this->get(route('panel.fish_daily.care'))->assertOk()->assertSee('এই খরচ কোন চক্রের?');
        $open = BeforeFish::loose($this->business, [(string) $batch->livestock_unit_id])[(string) $batch->livestock_unit_id];
        $this->assertSame([40000], $open['costs']->pluck('paisa')->all());
        $said = route('panel.fish_daily.care.said', $batch->livestock_unit_id);
        $this->from($page)->post($said, ['of_cycle' => (string) $batch->id])->assertSessionHasErrors('records');
        $this->from($page)->post($said, ['of_cycle' => (string) $batch->id, 'costs' => [$open['costs'][0]->voucher_id]])->assertSessionHasNoErrors();
        $this->from($page)->post($said, ['of_cycle' => (string) $batch->id, 'costs' => [$open['costs'][0]->voucher_id]])->assertSessionHas('success', __('fish_daily.nothing_new'));
        $this->assertSame([[90000, 40000], []], [BeforeFish::of($batch)['costs']->pluck('paisa')->sortDesc()->values()->all(), BeforeFish::loose($this->business, [(string) $batch->livestock_unit_id])]);

        // One taken back is out of it; the rest can be taken apart, though the cycle is over.
        PondCosts::undo(Voucher::query()->findOrFail($open['costs'][0]->voucher_id), 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame([90000], BeforeFish::of($batch)['costs']->pluck('paisa')->all());
        $this->post(route('panel.fish_daily.care.part', $batch))->assertRedirect($page);
        $this->assertCount(0, BeforeFish::of($batch)['costs']);
        app()->setLocale('en');
        $this->get($page)->assertOk()->assertSee('Which cycle was this for?')->assertDontSee('fish_daily.');
    }

    public function test_a_bill_of_the_old_cycle_after_the_next_one_began(): void
    {
        $old = $this->over();
        $next = $this->cycle($old->unit, ['starts_on' => '2026-12-18', 'title' => 'পরের চক্র']);
        // By its day each goes to its own cycle; the late bill is said to be for the old one; the pond alone when he says so.
        $this->cost($old, ['cost_paisa' => 1000]);
        $this->cost($old, ['cost_paisa' => 2000, 'done_on' => $this->today]);
        $this->cost($old, ['cost_paisa' => 4000, 'done_on' => $this->today, 'of_cycle' => (string) $old->id]);
        $this->cost($old, ['cost_paisa' => 8000, 'done_on' => $this->today, 'of_cycle' => 'pond']);
        $money = UnitMoney::of($this->business, null, $this->today);
        $this->assertSame([1000, 2000, 12000], [$money['b-'.$old->id]['cost'], $money['b-'.$next->id]['cost'], $money['u-'.$old->livestock_unit_id]['cost']]);
        $this->assertSame([[4000], []], [BeforeFish::of($old)['costs']->pluck('paisa')->all(), BeforeFish::of($next)['costs']->pluck('paisa')->all()]);
        // The bill of the old cycle is not offered to the new one.
        $this->assertCount(0, BeforeFish::open($next)['costs']);
        $this->get(route('panel.fish_daily.care'))->assertOk();
    }

    public function test_feed_and_medicine_that_were_forgotten(): void
    {
        $batch = $this->over();
        $pond = ['ponds' => [(string) $batch->livestock_unit_id]];
        $feed = $this->feed('ভাসমান খাবার', '100', '50');
        $give = fn (array $data) => $this->from(route('panel.fish_daily.together'))->post(route('panel.fish_daily.together.store'), $data + $pond + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-12', 'feed' => '১০', 'unit' => 'kg', 'name' => 'খাবার']);
        $this->get(route('panel.fish_daily.together'))->assertOk()->assertSee('শীতের চক্র');
        // Out of the stock, or on a day the fish were no longer there: no, and why.
        $give(['from' => (string) $feed->id])->assertSessionHasErrors('from');
        $give(['done_on' => $this->today, 'of_cycle' => (string) $batch->id])->assertSessionHasErrors('done_on');
        $this->assertSame([0, 100.0], [$this->there('feed')->count(), $this->stock($feed)]);
        $give(['from' => 'bought', 'cost' => '৭০০', 'pay' => 'now', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors();
        $this->assertSame([70000, 10.0], [UnitMoney::of($this->business, null, $this->today)['b-'.$batch->id]['feed'], FishBook::kilos($this->business, [(string) $batch->id])[(string) $batch->id]]);

        $care = fn (array $data) => $this->from(route('panel.fish_daily.care.create'))->post(route('panel.fish_daily.care.store'), $data + $pond + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-12', 'what' => 'medicine', 'name' => 'ঔষধ', 'source' => 'none', 'qty' => '1', 'unit' => 'kg']);
        $this->get(route('panel.fish_daily.care.create'))->assertOk()->assertSee('এই খরচ কোন চক্রের?');
        $care([])->assertSessionHasNoErrors();
        $this->assertSame((string) $batch->id, (string) $this->there('treatment')->sole()->livestock_batch_id);
        // Lime out of the stock stands on the pond and is said to be for the cycle.
        $care(['what' => 'lime', 'source' => 'stock', 'item_id' => (string) $feed->id, 'qty' => '2'])->assertSessionHasNoErrors();
        $this->assertSame([98.0, null], [$this->stock($feed), $this->there('water')->sole()->livestock_batch_id]);
        $this->assertCount(1, BeforeFish::of($batch)['records']);
        // Fish and weights of a cycle that is over are refused as before.
        try {
            Records::write($batch->unit, $batch, 'death', ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-12', 'heads' => 1, 'late' => true], (string) $this->user->id);
            $this->fail('a death on a closed cycle');
        } catch (\App\Modules\Livestock\Support\LivestockException $e) {
            $this->assertSame('batch_closed', $e->reason);
        }
        // What was written late can be taken back without opening the cycle.
        Records::cancel($this->there('feed')->sole(), 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame(0, UnitMoney::of($this->business, null, $this->today)['b-'.$batch->id]['feed'] ?? 0);
        $this->assertFalse($batch->fresh()->runsNow());
    }

    public function test_one_pond_is_over_and_the_other_still_has_fish(): void
    {
        $over = $this->over();
        $runs = $this->fish('ছোট পুকুর', 10, ['starts_on' => '2026-12-05', 'title' => 'চালু চক্র']);
        $ponds = ['ponds' => [(string) $over->livestock_unit_id, (string) $runs->livestock_unit_id], 'how' => 'size'];
        // 20 and 10 decimals: two thirds and one third, each on its own cycle.
        $this->cost($over, $ponds + ['cost_paisa' => 90000]);
        $this->post(route('panel.fish_daily.together.store'), $ponds + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-12', 'feed' => '9', 'unit' => 'kg', 'from' => 'bought', 'cost' => '600', 'pay' => 'now', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors();
        $money = UnitMoney::of($this->business, null, $this->today);
        $this->assertSame([60000, 40000, 30000, 20000], [$money['b-'.$over->id]['other'], $money['b-'.$over->id]['feed'], $money['b-'.$runs->id]['other'], $money['b-'.$runs->id]['feed']]);
        Records::cancel($this->there('feed')->first(), 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertCount(0, $this->there('feed'));
        $this->assertSame([60000, 30000], [UnitMoney::of($this->business, null, $this->today)['b-'.$over->id]['cost'], UnitMoney::of($this->business, null, $this->today)['b-'.$runs->id]['cost']]);
    }

    public function test_other_people_and_other_entries(): void
    {
        $batch = $this->over();
        $voucher = $this->cost($batch);
        // Put right on the common page: still on the cycle that is over.
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-10', 'notes' => 'বিদ্যুৎ', 'lines' => [['account_id' => $this->account('5180'), 'amount_paisa' => 60000, 'operation_id' => (string) $batch->operation_id]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 60000]]]);
        Vouchers::correct($voucher, 'টাকাটা কম লেখা ছিল', $header, $lines, (string) $this->user->id);
        $this->assertSame(60000, UnitMoney::of($this->business, null, $this->today)['b-'.$batch->id]['cost']);
        $this->assertSame(60000, FishBook::of($this->business, '2026-12-01', $this->today, $batch)['sum']['money']['other']);
        // Income has no place there any more.
        try {
            CategoryVouchers::record($this->business, 'income', ['voucher_date' => '2026-12-10', 'operation_id' => (string) $batch->operation_id, 'lines' => [['account_id' => (string) \App\Models\Account::query()->where('is_category', true)->where('account_type', 'income')->where('requires_party', false)->value('id'), 'amount_paisa' => 100]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 100]]], (string) $this->user->id);
            $this->fail('income on a closed cycle');
        } catch (\App\Modules\Vouchers\Support\VoucherException $e) {
            $this->assertSame('operation_closed', $e->codeKey);
        }
        // The pond of another farm is not there at all, even when nothing is chosen; a cycle of another pond of one's own is a word on the form.
        $this->post(route('panel.fish_daily.care.said', (string) Str::uuid()), ['of_cycle' => (string) $batch->id, 'costs' => [(string) $voucher->id]])->assertNotFound();
        $this->post(route('panel.fish_daily.care.said', (string) Str::uuid()))->assertNotFound();
        $other = $this->fish('ছোট পুকুর', 10, ['starts_on' => '2026-12-05', 'title' => 'চালু চক্র']);
        $this->post(route('panel.fish_daily.care.said', $other->livestock_unit_id), ['of_cycle' => (string) $batch->id, 'costs' => [(string) $voucher->id]])->assertSessionHasErrors('of_cycle');
        $this->post(route('panel.fish_daily.care.part', (string) Str::uuid()))->assertSessionHasErrors();
    }
}
