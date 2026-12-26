<?php

namespace App\Modules\MilkBills\Tests;

use App\Models\Voucher;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\MilkBills\Database\Seeders\MilkDemo;
use App\Modules\MilkBills\Models\MilkBill;
use App\Modules\MilkBills\Support\BillMoney;
use App\Modules\MilkBills\Support\BillPaper;
use App\Modules\MilkBills\Support\MilkBills;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkRounds\Models\MilkDelivery;
use App\Modules\MilkRounds\Tests\MilkSetup;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M58.05 Bills of milk: the sum to the paisa, once and only once, the shares of the cows, what is paid, taking back from three pages, papers, rights. Added by hand (batch 36). */
class MilkBillsTest extends TestCase
{
    use MilkSetup;
    use RefreshDatabase;

    private function pay(MilkCustomer $c, string $taka, string $day = '2026-12-22'): void
    {
        SalesService::createCollection($this->business, ['party_id' => (string) $c->party_id, 'voucher_date' => $day, 'payments' => [['account_id' => $this->account('1010'), 'amount' => $taka]]], (string) $this->user->id);
    }

    /** @return array{paid: int, owed: int, due: int, state: string} */
    private function money(MilkBill $bill): array
    {
        return BillMoney::of($this->business, collect([$bill->fresh(['trade', 'customer'])]))[(string) $bill->getKey()];
    }

    public function test_the_sum_is_the_sum_of_the_deliveries_at_the_price_of_their_day(): void
    {
        [$lali, $kali] = [$this->dairyCow('লালী'), $this->dairyCow('কালী')];
        $c = $this->customer('রফিক', 2, 1);
        $this->price(80);
        $this->price(85, '2026-12-11');
        $this->milk($lali, '2026-12-10', 'morning', 7);
        $this->milk($kali, '2026-12-11', 'morning', 3.33);
        $this->milk($kali, '2026-12-15', 'morning', 50);

        // 1.25 x 80 = 100; 0.33 x 85 = 28.05; 1.11 x 63.33 = 70.2963, whole paisa on each row.
        $this->give([$c->id => 1.25], '2026-12-10');
        $this->give([$c->id => 0.33], '2026-12-11');
        $this->give([$c->id => 1.11], '2026-12-11', 'evening');
        MilkDelivery::query()->where('time', 'evening')->first()->forceFill(['price_paisa' => 6333, 'price_note' => 'ফ্যাট'])->save();
        $this->give([$c->id => 0.0], '2026-12-12');
        $this->assertSame(['litres' => 2.69, 'paisa' => 10000 + 2805 + 7030], MilkBills::open($this->business, '2026-12-01', '2026-12-31'));

        $bill = $this->bill($c, less: 35, note: 'ভাংতি');
        $this->assertSame([19835, 35, 19800, 2.69, '2026-12-10', '2026-12-11'], [$bill->gross_paisa, $bill->less_paisa, $bill->total_paisa, $bill->litres, $bill->from_on->toDateString(), $bill->to_on->toDateString()]);
        $lines = BillPaper::lines($this->business, [$bill])[(string) $bill->getKey()];
        $this->assertSame([10000, 2805, 7030], array_column($lines, 'paisa'));
        $this->assertSame([8000, 8500, 6333], array_column($lines, 'price'));

        // The ledger, the dues and the cows (by the milk of the days of the bill alone) agree to the paisa.
        $voucher = $bill->trade->voucher;
        $this->assertSame([19800, 19800, 19800, '2026-12-11', 0], [(int) $voucher->total_paisa, $this->owes($c), $this->balance('1100'), $voucher->voucher_date->toDateString(), $this->milkMoney()]);
        $this->assertSame(19800, $this->milkMoney($lali) + $this->milkMoney($kali));
        $this->assertSame((int) round(19800 * 3.33 / 10.33), $this->milkMoney($kali));
        $this->assertSame($this->milkMoney($lali), UnitMoney::of($this->business, null, '2026-12-31')['u-'.$lali->id]['income']);

        // A price changed afterwards moves nothing that is on a bill.
        $this->price(99);
        $this->assertSame([19835, ['litres' => 0.0, 'paisa' => 0]], [array_sum(array_column(BillPaper::lines($this->business, [$bill])[(string) $bill->getKey()], 'paisa')), MilkBills::open($this->business, '2026-12-01', '2026-12-31')]);

        // Milk of the rounds is sold on its day; the sale of the bill does not count again.
        $went = MilkFigures::went($this->business, '2026-12-01', '2026-12-31');
        $this->assertSame(['2026-12-10' => 1.25, '2026-12-11' => 1.44], array_map(fn ($w) => round($w['sold'], 2), $went));
    }

    public function test_one_press_for_everybody_and_no_milk_on_two_bills(): void
    {
        [$a, $b, $none] = [$this->customer('রফিক'), $this->customer('সালমা'), $this->customer('কেউ না')];
        $this->give([$a->id => 2.0, $b->id => 1.0], '2026-12-05');
        $this->give([$a->id => 2.0, $b->id => 1.0], '2026-12-06');
        // Without a price there is no bill.
        $this->clean($this->get(route('panel.milk_bills.create')))->assertSee(__('milk_customers.prices.title'))->assertDontSee(__('milk_bills.make_these'));
        $this->assertSame('bill_price', $this->milkRefusal(fn () => $this->bill($a)));
        $this->price(80);
        $this->clean($this->get(route('panel.milk_bills.create')))->assertSee('৩২০')->assertSee(__('milk_bills.make_these'))->assertDontSee('কেউ না');

        $form = ['form_key' => (string) Str::uuid(), 'from' => '2026-12-01', 'to' => '2026-12-22', 'customers' => [$a->id, $b->id], 'seen' => [$a->id => 32000, $b->id => 16000], 'less' => [$b->id => '১০'], 'less_note' => [$b->id => 'ভাংতি']];
        $this->post(route('panel.milk_bills.store'), ['customers' => []] + $form)->assertSessionHasErrors('customers');
        $this->post(route('panel.milk_bills.store'), ['to' => '2026-12-30'] + $form)->assertSessionHasErrors('to');
        $this->post(route('panel.milk_bills.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.milk_bills.index', ['month' => '2026-12']));
        $this->assertSame([2, 32000, 15000, 47000], [MilkBill::query()->count(), $this->owes($a), $this->owes($b), $this->balance('1100')]);

        // The same form again, and another form for the same milk.
        $this->post(route('panel.milk_bills.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.milk_bills.store'), ['form_key' => (string) Str::uuid()] + $form)->assertRedirect(route('panel.milk_bills.create', ['from' => '2026-12-01', 'to' => '2026-12-22']))->assertSessionHas('refused');
        $this->assertSame([2, 2, 47000], [MilkBill::query()->count(), LivestockTrade::query()->count(), $this->balance('1100')]);
        $this->assertSame('bill_nothing', $this->milkRefusal(fn () => $this->bill($a)));

        // Milk written later comes on the next bill, alone.
        $this->give([$a->id => 1.0], '2026-12-06', 'evening');
        $this->clean($this->get(route('panel.milk_bills.index')))->assertSee('রফিক')->assertSee('৪৭০');
        $this->assertSame([8000, 1.0], [($next = $this->bill($a))->total_paisa, $next->litres]);
        $this->assertSame(40000, $this->owes($a));
    }

    public function test_what_was_changed_while_the_page_was_open_is_refused_and_the_others_get_their_bill(): void
    {
        [$a, $b] = [$this->customer('রফিক'), $this->customer('সালমা')];
        $this->price(80);
        $this->give([$a->id => 2.0, $b->id => 1.0], '2026-12-05');
        $form = ['form_key' => (string) Str::uuid(), 'from' => '2026-12-01', 'to' => '2026-12-22', 'customers' => [$a->id, $b->id], 'seen' => [$a->id => 16000, $b->id => 8000], 'less' => [$b->id => '80']];
        $this->give([$a->id => 3.0], '2026-12-05');
        $this->followingRedirects()->post(route('panel.milk_bills.store'), $form)->assertOk()->assertSee(__('milk_customers.errors.bill_changed'))->assertSee(__('milk_customers.errors.bill_less'))->assertSee('২৪০');
        $this->assertSame([0, 0, 0], [MilkBill::query()->count(), LivestockTrade::query()->count(), Voucher::query()->count()]);
        $out = MilkBills::make($this->business, '2026-12-01', '2026-12-22', [$a->id => ['seen' => 1, 'less' => 0, 'note' => null], $b->id => ['seen' => 8000, 'less' => 0, 'note' => null]], (string) Str::uuid(), (string) $this->user->id);
        $this->assertSame([1, [$a->id]], [count($out['made']), array_keys($out['refused'])]);
        $this->assertSame('bill_days', $this->milkRefusal(fn () => $this->bill($a, '2026-01-01', '2026-12-22')));
    }

    public function test_money_pays_the_oldest_first(): void
    {
        $c = $this->customer('রফিক');
        $this->price(100);
        $this->give([$c->id => 3.0], '2026-12-05');
        $this->give([$c->id => 2.0], '2026-12-15');
        $first = $this->bill($c, '2026-12-01', '2026-12-10');
        $second = $this->bill($c, '2026-12-11', '2026-12-20');
        $this->assertSame([['paid' => 0, 'owed' => 30000, 'due' => 50000, 'state' => 'due'], ['paid' => 0, 'owed' => 20000, 'due' => 50000, 'state' => 'due']], [$this->money($first), $this->money($second)]);
        $this->pay($c, '350');
        $this->assertSame([['paid' => 30000, 'owed' => 0, 'due' => 15000, 'state' => 'paid'], ['paid' => 5000, 'owed' => 15000, 'due' => 15000, 'state' => 'part']], [$this->money($first), $this->money($second)]);

        // Something else he bought later is a newer debt than the milk.
        $calf = $this->dairyCow('বাছুর');
        $this->trade('sale', $calf, ['amount_paisa' => 100000], ['party_id' => (string) $c->party_id, 'pay' => 'due', 'done_on' => '2026-12-21']);
        $this->pay($c, '150');
        $this->assertSame(['paid', 100000], [$this->money($second)['state'], $this->money($second)['due']]);
        // Paid ahead: the next bill takes it.
        $this->pay($c, '1100');
        $this->give([$c->id => 2.0], '2026-12-22');
        $third = $this->bill($c);
        $this->assertSame(['paid' => 10000, 'owed' => 10000, 'due' => 10000, 'state' => 'part'], $this->money($third));
        $this->clean($this->get(route('panel.milk_bills.index', ['state' => 'due'])))->assertSee(__('milk_bills.left', ['sum' => '৳১০০']));
    }

    public function test_taking_back_frees_the_milk_from_the_page_of_the_bill_the_sale_and_the_voucher(): void
    {
        $cow = $this->dairyCow();
        $c = $this->customer('রফিক');
        $this->price(80);
        $this->milk($cow, '2026-12-05', 'morning', 5);
        $this->give([$c->id => 2.0], '2026-12-05');
        $reason = 'ভুল দামে হয়েছিল';
        $ways = [
            fn (MilkBill $b) => $this->post(route('panel.milk_bills.undo', $b), ['reason' => $reason])->assertSessionHasNoErrors()->assertRedirect(),
            fn (MilkBill $b) => Trades::undo($b->trade, $reason, (string) $this->user->id),
            fn (MilkBill $b) => Vouchers::reverse($b->trade->voucher, $reason, (string) $this->user->id),
        ];

        foreach ($ways as $i => $way) {
            $bill = $this->bill($c);
            $this->assertSame([16000, 16000, 1], [$this->owes($c), $this->milkMoney($cow), MilkDelivery::query()->whereNotNull('milk_bill_id')->count()]);
            $way($bill);
            $this->assertSame([0, 0, 0, true, 16000], [$this->owes($c), $this->milkMoney($cow), MilkDelivery::query()->where(fn ($q) => $q->whereNotNull('milk_bill_id')->orWhereNotNull('billed_price_paisa'))->count(), MilkBill::query()->find($bill->id)->isUndone(), MilkBills::open($this->business, '2026-12-01', '2026-12-31')['paisa']], "way {$i}");
            $this->assertSame('undone', $this->money($bill)['state']);
        }

        $this->expectException(LivestockBooksException::class);
        MilkBills::undo($bill->fresh(), $reason, (string) $this->user->id);
    }

    public function test_the_page_the_papers_and_the_message(): void
    {
        $cow = $this->dairyCow('Lali');
        $c = $this->customer('Rafiq', 2, null, ['kind' => 'shop']);
        $d = $this->customer('Salma');
        $c->party->forceFill(['mobile' => '+8801712345678'])->save();
        $this->price(80);

        foreach (range(1, 14) as $n) {
            $day = sprintf('2026-12-%02d', $n);
            $this->milk($cow, $day, 'morning', 5);
            $this->give([$c->id => 2.0, $d->id => 1.0], $day);
        }

        [$bill, $other] = [$this->bill($c, less: 5000, note: 'Round sum'), $this->bill($d)];
        $this->pay($c, '1000');
        $this->language('en');
        $urls = [route('panel.milk_bills.index'), route('panel.milk_bills.create'), route('panel.milk_bills.show', $bill), route('panel.milk_customers.show', $c)];

        foreach ($urls as $url) {
            $this->english($url);
            $this->get($url)->assertDontSee('1712345678');
        }

        $this->get(route('panel.milk_bills.show', $bill))->assertSee('Round sum')->assertSee(__('milk_bills.shares'))->assertSee(route('panel.collections.create', ['party' => $c->party_id]), false)->assertSee(route('panel.parties.reminder_create', ['party' => [$c->party_id]]), false)->assertSee('Owed in all ৳1,190');
        $this->get(route('panel.milk_bills.print', $bill))->assertOk()->assertSee('Rafiq')->assertSee('1,190')->assertDontSee('Salma')->assertDontSee('1712345678');
        $this->assertSame(2, substr_count((string) $this->get(route('panel.milk_bills.all', ['month' => '2026-12']))->assertOk()->assertSee('Salma')->getContent(), '<div class="bill">'));

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.milk_bills.index', ['export' => $format]))->assertOk();
        }

        $this->assertStringContainsString('Rafiq', $this->get(route('panel.milk_bills.index', ['export' => 'csv']))->getContent());
        MilkBills::undo($other, 'Wrong price here', (string) $this->user->id);
        $this->english(route('panel.milk_bills.show', $other));
        $this->english(route('panel.milk_bills.index', ['state' => 'undone']));
        $this->get(route('panel.milk_bills.print', $other))->assertNotFound();
        $this->language('bn');
        $this->clean($this->get(route('panel.milk_bills.show', $bill)))->assertSee('মোট বাকি ৳১,১৯০');
    }

    public function test_a_medicine_written_after_the_round_is_pointed_out_before_the_bill(): void
    {
        $cow = $this->dairyCow();
        $c = $this->customer('রফিক');
        $this->price(80);
        $this->milk($cow, '2026-12-20', 'morning', 5);
        $this->give([$c->id => 2.0], '2026-12-20');
        $this->assertSame([], MilkBills::unasked($this->business, '2026-12-01', '2026-12-22'));
        $this->record($cow, 'treatment', ['done_on' => '2026-12-19', 'name' => 'ওষুধ', 'wait' => ['milk' => 3]]);
        $this->assertSame([['day' => '2026-12-20', 'time' => 'morning']], MilkBills::unasked($this->business, '2026-12-01', '2026-12-22'));
        $this->clean($this->get(route('panel.milk_bills.create')))->assertSee(__('milk_bills.unasked'));
        $this->give([], '2026-12-20', 'morning', ['answer' => 'mixed', 'reason' => 'ডাক্তার মানা করেননি']);
        $this->assertSame([], MilkBills::unasked($this->business, '2026-12-01', '2026-12-22'));
        // The days were asked on the round: the bill does not ask again.
        $this->assertSame([16000, null], [($bill = $this->bill($c))->total_paisa, $bill->trade->wait_until]);
        // What was said stands while the milk is on a bill.
        $this->give([], '2026-12-20', 'morning', ['answer' => 'kept']);
        $this->assertSame(0, DB::table('livestock_milk_kept')->count());
    }

    public function test_rights_and_another_farm(): void
    {
        $c = $this->customer('রফিক');
        $this->price(80);
        $this->give([$c->id => 2.0]);
        $bill = $this->bill($c);
        $this->only(['agri.livestock.unit.view', 'agri.livestock.milk.deliver']);

        foreach ([route('panel.milk_bills.index'), route('panel.milk_bills.show', $bill), route('panel.milk_bills.print', $bill), route('panel.milk_bills.create')] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->only(['agri.livestock.unit.view', 'agri.livestock.milk.view']);
        $this->clean($this->get(route('panel.milk_bills.show', $bill)))->assertDontSee(__('milk_bills.undo'))->assertDontSee(__('milk_bills.shares'));
        $this->get(route('panel.milk_bills.create'))->assertForbidden();
        $this->post(route('panel.milk_bills.store'), [])->assertForbidden();
        $this->post(route('panel.milk_bills.undo', $bill), ['reason' => 'ভুল দামে হয়েছিল'])->assertForbidden();

        [, $other] = $this->owner('dairy');
        $this->livestockOn($other);
        $this->freshAccess();

        foreach ([route('panel.milk_bills.show', $bill), route('panel.milk_bills.print', $bill)] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->post(route('panel.milk_bills.undo', $bill), ['reason' => 'ভুল দামে হয়েছিল'])->assertNotFound();
        $this->post(route('panel.milk_bills.store'), ['form_key' => (string) Str::uuid(), 'from' => '2026-12-01', 'to' => '2026-12-22', 'customers' => [$c->id], 'seen' => [$c->id => 16000]]);
        $this->assertSame(1, DB::table('milk_bills')->count());
        $this->get(route('panel.milk_bills.index'))->assertOk()->assertDontSee('রফিক');
    }

    public function test_the_demo(): void
    {
        [$a, $b] = [$this->dairyCow('লালী', ['got_on' => '2026-11-01']), $this->dairyCow('কালী', ['got_on' => '2026-11-01'])];

        foreach (range(2, 21) as $n) {
            $this->milk($a, sprintf('2026-12-%02d', $n), 'morning', 6);
        }

        $this->record($b, 'treatment', ['done_on' => '2026-12-20', 'name' => 'ওষুধ (নমুনা)', 'wait' => ['milk' => 3]]);
        MilkDemo::fill($this->business, (string) $this->user->id);
        MilkDemo::fill($this->business, (string) $this->user->id);
        $this->assertSame([5, 1, 200], [MilkCustomer::query()->count(), MilkBill::query()->count(), MilkDelivery::query()->count()]);
        $this->assertSame('part', $this->money(MilkBill::query()->sole())['state']);
        $this->clean($this->get(route('panel.milk_bills.index')))->assertSee('নমুনা মিষ্টি ঘর');
        $this->clean($this->get(route('panel.milk_rounds.index', ['day' => '2026-12-21', 'time' => 'morning'])));
    }

    public function test_a_cow_sold_in_the_month_keeps_her_part_of_the_bill(): void
    {
        [$a, $b] = [$this->dairyCow('লালী'), $this->dairyCow('কালী')];
        $this->price(80);
        $c = $this->customer('করিম');
        $this->milk($a, '2026-12-05', 'morning', 6);
        $this->milk($b, '2026-12-05', 'morning', 3);
        $this->give([(string) $c->id => 3], '2026-12-05');
        $this->trade('sale', $b, ['amount_paisa' => 5000000], ['done_on' => '2026-12-10']);
        $this->milk($a, '2026-12-15', 'morning', 6);
        $this->give([(string) $c->id => 1.5], '2026-12-15');
        // 360 taka over 12 and 3 litres.
        $bill = $this->bill($c);
        $this->assertSame([36000, 28800, 7200, 0], [$bill->total_paisa, $this->milkMoney($a), $this->milkMoney($b), $this->milkMoney()]);
    }
}
