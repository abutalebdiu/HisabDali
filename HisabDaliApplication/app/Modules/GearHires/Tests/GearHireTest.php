<?php

namespace App\Modules\GearHires\Tests;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\EventBookings\Database\Seeders\CateringDemoSeeder;
use App\Modules\EventGears\Models\EventGearCount;
use App\Modules\EventGears\Support\Gears;
use App\Modules\EventMoney\Support\EventDues;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\EventProfit\Support\ProfitBook;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\GearHires\Support\HireList;
use App\Modules\GearHires\Support\HireMoney;
use App\Modules\GearHires\Support\HireNews;
use App\Modules\GearHires\Support\HireReport;
use App\Modules\GearHires\Support\Hires;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M68.05 Lending: promised, out, back in parts, billed once with the deposit; the pages say what the books say, also when a paper is taken back elsewhere. Added by hand (batch 41). */
class GearHireTest extends TestCase
{
    use HireSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGears();
    }

    public function test_promised_with_a_price_that_stays(): void
    {
        $form = $this->key();
        $hire = $this->hire(['form_key' => $form, 'carry_words' => 'ভ্যান', 'carry_paisa' => 50000, 'place' => 'মাঠের পাশে', 'discount_type' => 'amount', 'discount_value' => '200']);
        $this->assertSame((string) $hire->id, (string) $this->hire(['form_key' => $form])->id);
        // 200 × 7 × 2 + 20 × 60 × 2 = 5,200; and carrying 500 less 200.
        $this->assertSame([2, 570000, 20000, 550000, 'planned'], [$hire->days, $hire->goods_paisa, $hire->discount_paisa, $hire->total_paisa, $hire->operation->status]);
        $this->assertStringNotContainsString('মাঠের', (string) DB::table('gear_hires')->value('place'));
        Gears::save($this->centre, $this->chair, ['name' => 'চেয়ার', 'kind' => 'chair', 'unit' => 'piece', 'day_paisa' => 900, 'event_paisa' => 5000, 'worth_paisa' => 60000, 'sort' => 1], $this->by);

        // More chairs, a day longer: the old price stays, also for who may not give another one.
        $lines = fn (int $n) => [(string) $this->chair->id => ['qty' => $n, 'rent_by' => 'day'], (string) $this->table->id => ['qty' => 20, 'rent_by' => 'day']];
        Hires::change($hire, ['out_on' => '2027-01-10', 'back_on' => '2027-01-13', 'days' => 3, 'lines' => $lines(300)], $this->by);
        $this->assertSame([(300 * 700 + 20 * 6000) * 3, 20000], [$hire->goods_paisa, $hire->discount_paisa]);
        $this->assertSame([700, 45000], [$hire->lines()->first()->rate_paisa, $hire->lines()->first()->worth_paisa]);

        $this->refused('gear_hires.price_right', fn () => $this->hire(['own_price' => false, 'lines' => [(string) $this->chair->id => ['qty' => 1, 'rent_by' => 'day', 'rate_paisa' => 100]]]));
        $this->refused('gear_hires.no_price', fn () => $this->hire(['lines' => [(string) $this->pandal->id => ['qty' => 1, 'rent_by' => 'day']]]));
        $this->refused('gear_hires.nothing', fn () => $this->hire(['lines' => []]));
        $this->refused('gear_hires.day_back', fn () => $this->hire(['back_on' => '2027-01-09']));
        $this->refused('gear_hires.discount_over', fn () => $this->hire(['discount_type' => 'amount', 'discount_value' => '6001']));
        // Without a price in the list whoever writes types one.
        $this->assertSame(500000, $this->hire(['own_price' => false, 'lines' => [(string) $this->pandal->id => ['qty' => 1, 'rent_by' => 'day', 'rate_paisa' => 250000]]])->total_paisa);
        $this->assertSame(['customer'], DB::table('party_roles')->distinct()->pluck('role_key')->all());
    }

    public function test_a_discount_counts_against_the_limit_of_the_person(): void
    {
        $user = $this->only(['service.events.hire.view', 'service.events.hire.record', 'service.events.hire.manage']);

        try {
            Hires::create($this->centre, ['form_key' => $this->key(), 'party_id' => (string) $this->hasan->id, 'out_on' => '2027-01-10', 'back_on' => '2027-01-11', 'own_price' => true, 'discount_type' => 'percent', 'discount_value' => '50', 'lines' => [(string) $this->chair->id => ['qty' => 100]]], (string) $user->id);
            $this->fail('No limit.');
        } catch (SalesException) {
            $this->assertSame(0, GearHire::query()->count());
        }
    }

    public function test_the_same_chairs_are_not_promised_twice(): void
    {
        $all = fn (int $n, array $more = []) => $this->hire($more + ['lines' => [(string) $this->chair->id => ['qty' => $n, 'rent_by' => 'day']]]);
        $all(400);
        $this->refused('event_gears.short', fn () => $all(300, ['out_on' => '2027-01-12', 'back_on' => '2027-01-14']));
        $this->refused('event_gears.short_words', fn () => $all(300, ['short' => true]));
        $all(300, ['out_on' => '2027-01-13', 'back_on' => '2027-01-14']);
        $this->assertSame('মতিন থেকে ১০০', $all(300, ['short' => true, 'short_words' => 'মতিন থেকে ১০০'])->short_words);
        $this->assertSame(-100, Gears::free($this->centre, '2027-01-10', '2027-01-12')[(string) $this->chair->id]);
        // The things are locked in the order of their id before anything is looked up.
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->hire(['out_on' => '2027-03-10', 'back_on' => '2027-03-11']);
        $asked = array_column(DB::getQueryLog(), 'query');
        $at = fn (string $like) => array_key_first(array_filter($asked, fn (string $q) => preg_match($like, $q) === 1));
        $this->assertNotNull($lock = $at('/from "event_gears".*order by "id" asc for update/'));
        $this->assertLessThan($at('/from "event_gear_counts"/'), $lock);
        $this->assertLessThan($at('/insert into "gear_hires"/'), $lock);
    }

    /** Two real connections: the second waits for the first, and then finds too few chairs. */
    public function test_two_at_once_never_promise_the_same_chairs(): void
    {
        $was = DB::getDefaultConnection();

        foreach (['one', 'two'] as $name) {
            config(['database.connections.'.$name => config('database.connections.'.$was)]);
        }

        [$one, $two] = [DB::connection('one'), DB::connection('two')];
        $id = array_map(fn () => (string) Str::uuid(), array_flip(['user', 'business', 'party', 'asset', 'gear', 'count', 'hire', 'line']));
        $of = ['business_id' => $id['business']];

        try {
            $one->table('users')->insert(['id' => $id['user'], 'name' => 'দুইজন', 'password' => 'x']);
            $one->table('businesses')->insert(['id' => $id['business'], 'owner_id' => $id['user'], 'name' => 'এক সাথে', 'type' => 'catering', 'district' => 'dhaka', 'upazila' => 'সাভার']);
            $one->table('parties')->insert($of + ['id' => $id['party'], 'name' => 'করিম', 'status' => 'active']);
            $one->table('assets')->insert($of + ['id' => $id['asset'], 'asset_type' => 'event_gear', 'code' => 'T-1', 'name' => 'চেয়ার', 'ownership' => 'own', 'status' => 'active']);
            $one->table('event_gears')->insert($of + ['id' => $id['gear'], 'name' => 'চেয়ার', 'kind' => 'chair', 'day_paisa' => 700, 'asset_id' => $id['asset']]);
            $one->table('event_gear_counts')->insert($of + ['id' => $id['count'], 'gear_id' => $id['gear'], 'day' => '2026-12-29', 'change' => 100, 'reason' => 'start']);
            $two->statement("set lock_timeout = '150ms'");
            $on = function (string $name, \Closure $do) use ($was): void {
                DB::setDefaultConnection($name);

                try {
                    $do();
                } finally {
                    DB::setDefaultConnection($was);
                }
            };
            $promise = fn () => $on('two', fn () => Hires::create(Business::query()->findOrFail($id['business']), ['form_key' => $this->key(), 'party_id' => $id['party'], 'out_on' => '2027-01-10', 'back_on' => '2027-01-11', 'own_price' => true, 'lines' => [$id['gear'] => ['qty' => 60]]], $id['user']));

            $one->beginTransaction();
            $on('one', fn () => $this->assertCount(1, Gears::lock(Business::query()->findOrFail($id['business']), [$id['gear']])));
            $one->table('operations')->insert($of + ['id' => $id['hire'], 'operation_type' => 'gear_hire', 'code' => 'GH-T', 'title' => 'চেয়ার', 'status' => 'planned', 'starts_on' => '2027-01-10']);
            $one->table('gear_hires')->insert($of + ['id' => $id['hire'], 'operation_id' => $id['hire'], 'party_id' => $id['party'], 'out_on' => '2027-01-10', 'back_on' => '2027-01-11', 'form_key' => $this->key()]);
            $one->table('gear_hire_lines')->insert($of + ['id' => $id['line'], 'hire_id' => $id['hire'], 'gear_id' => $id['gear'], 'name' => 'চেয়ার', 'unit' => 'piece', 'qty' => 60]);

            try {
                $promise();
                $this->fail('The second did not wait for the first.');
            } catch (QueryException $e) {
                $this->assertSame('55P03', $e->getCode());
            }

            $one->commit();
            $this->refused('event_gears.short', $promise);
        } finally {
            DB::setDefaultConnection($was);

            foreach ([$one, $two] as $c) {
                while ($c->transactionLevel() > 0) {
                    $c->rollBack();
                }
            }

            foreach (['gear_hires', 'event_gears', 'assets', 'operations', 'parties'] as $table) {
                $one->table($table)->where('business_id', $id['business'])->delete();
            }

            $one->table('businesses')->where('id', $id['business'])->delete();
            $one->table('users')->where('id', $id['user'])->delete();
            DB::purge('one');
            DB::purge('two');
        }
    }

    public function test_out_back_in_parts_and_billed_once_with_the_deposit(): void
    {
        $hire = $this->gone(['amount' => '1000', 'deposit' => '3000']);
        $this->assertSame(['active', '2026-12-26'], [$hire->operation->status, $hire->gone_on->toDateString()]);
        $this->assertSame([-100000, -300000, 0], [$this->owed(), $this->balance('2140'), $this->balance('4090')]);
        $money = HireMoney::figures($hire);
        // A deposit is never counted as paid.
        $this->assertSame([520000, 100000, 420000, 300000], [$money['total'], $money['paid'], $money['due'], $money['deposit']]);
        [$chair, $table] = [$this->lineOf($hire, $this->chair), $this->lineOf($hire, $this->table)];

        $this->refused('gear_hires.more_than_out', fn () => Hires::comeBack($hire, [$chair => ['whole' => 199, 'broken' => 1, 'missing' => 1]], false, '2026-12-28', null, $this->key(), $this->by));
        $form = $this->key();
        Hires::comeBack($hire, [$chair => ['whole' => 150, 'broken' => 2]], false, '2026-12-28', null, $form, $this->by);
        Hires::comeBack($hire, [$chair => ['whole' => 150, 'broken' => 2]], false, '2026-12-28', null, $form, $this->by);
        $this->assertSame(598, Gears::have($this->chair));
        $this->refused('gear_hires.still_out', fn () => HireMoney::bill($hire, $this->form(), $this->by));
        $this->refused('gear_hires.day', fn () => Hires::comeBack($hire, [$chair => ['whole' => 1]], false, '2026-12-27', null, $this->key(), $this->by));
        Hires::comeBack($hire, [$chair => ['whole' => 45, 'missing' => 3], $table => ['whole' => 20]], false, '2026-12-29', 'বাকিটা', $this->key(), $this->by);
        $this->assertSame([595, 1], [Gears::have($this->chair), Hires::wasLate($hire)]);
        $this->assertSame([5, 225000], [$hire->lines()->first()->gone(), $hire->lines()->first()->worth()]);

        // Nothing is charged by itself.
        $this->refused('gear_hires.damage_waits', fn () => HireMoney::bill($hire, $this->form(), $this->by));
        $this->refused('gear_hires.damage_waits', fn () => Hires::charge($hire, 0, [], $this->by));
        Hires::charge($hire, 50000, [$chair => 200000], $this->by);
        $money = HireMoney::figures($hire);
        $this->assertSame([770000, 670000], [$money['total'], $money['due']]);
        $this->refused('gear_hires.seen', fn () => HireMoney::bill($hire, $this->form(['seen' => '1-2-3']), $this->by));

        // The customer pays ৳4,500 now: ৳2,200 comes out of the deposit, ৳800 goes back.
        $cash = $this->balance('1010');
        $form = $this->form(['amount' => '4500', 'seen' => HireMoney::seen($money)]);
        HireMoney::bill($hire, $form, $this->by);
        HireMoney::bill($hire, $form, $this->by);
        $money = HireMoney::figures($hire->fresh());
        $this->assertSame([GearHire::BACK, 'completed'], [$hire->fresh()->state, $hire->operation->fresh()->status]);
        $this->assertSame([770000, 770000, 0, 0, 0, 220000], [$money['total'], $money['paid'], $money['due'], $money['over'], $money['deposit'], $money['used']]);
        $this->assertSame([0, 0, $cash + 450000 - 80000], [$this->owed(), $this->balance('2140'), $this->balance('1010')]);
        $this->assertSame([1, 1], [Voucher::query()->where('voucher_type', 'sale')->count(), Voucher::query()->where('voucher_type', 'gear_deposit_back')->count()]);
        $sale = $hire->fresh()->bill;
        $this->assertSame((string) $hire->id, (string) $sale->operation_id);
        // The income is that of a service and carries the hire; the deposit is no income.
        $this->assertSame(770000, (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.code', 'like', '4%')->where('ledger_lines.operation_id', $hire->id)->sum(DB::raw('ledger_lines.credit - ledger_lines.debit')));
        // The common page of the customer sees the sale as paid too.
        $this->assertSame([], SalesBook::openSales((string) $this->centre->id, (string) $this->hasan->id));
        $this->assertBooks();
    }

    public function test_the_deposit_is_taken_for_what_is_owed_and_the_rest_stays_owed(): void
    {
        $hire = $this->gone(['deposit' => '3000']);
        Hires::comeBack($hire, [], true, '2026-12-28', null, $this->key(), $this->by);
        HireMoney::bill($hire, $this->form(), $this->by);
        $money = HireMoney::figures($hire->fresh());
        $this->assertSame([520000, 300000, 220000, 0, 220000], [$money['total'], $money['paid'], $money['due'], $money['deposit'], $this->owed()]);
        $this->assertSame([[(string) $hire->id], []], [HireList::query($this->centre, 'owes')->pluck('id')->all(), HireList::query($this->centre, 'give')->pluck('id')->all()]);
        HireMoney::take($hire, $this->form(['amount' => '2200']), $this->by);
        $this->assertSame([0, 0], [$this->owed(), HireMoney::figures($hire->fresh())['due']]);
        $this->assertSame([], HireList::query($this->centre, 'owes')->pluck('id')->all());
        $this->assertBooks();
    }

    public function test_taken_back_here_and_from_any_page(): void
    {
        $hire = $this->gone(['amount' => '1000', 'deposit' => '5000']);
        $chair = $this->lineOf($hire, $this->chair);
        Hires::comeBack($hire, [$chair => ['whole' => 198, 'missing' => 2]], false, '2026-12-28', null, $this->key(), $this->by);
        Hires::comeBack($hire, [], true, '2026-12-28', null, $this->key(), $this->by);
        Hires::charge($hire, 0, [$chair => 90000], $this->by);
        HireMoney::bill($hire, $this->form(), $this->by);
        // 6,100 less 1,000 paid = 5,100: the whole deposit, 100 is still owed.
        $this->assertSame([10000, 0], [$this->owed(), $this->balance('2140')]);

        $this->refused('gear_hires.reason', fn () => HireMoney::undoBill($hire, 'x', $this->by));
        HireMoney::undoBill($hire, 'ভুল হয়েছে', $this->by);
        $this->assertSame([GearHire::OUT, 'active', null], [$hire->state, $hire->operation->fresh()->status, $hire->voucher_id]);
        $this->assertSame([-100000, -500000], [$this->owed(), $this->balance('2140')]);
        $this->assertBooks();

        // The return is undone: they are out again, and on the number again.
        Hires::undoBack($hire, $this->by);
        $this->assertSame([598, 0], [Gears::have($this->chair), (int) $hire->lines()->reorder()->orderByDesc('position')->value('whole')]);
        Hires::undoBack($hire, $this->by);
        $this->assertSame([600, 0, 0], [Gears::have($this->chair), $hire->damage_paisa, (int) EventGearCount::query()->where('hire_id', $hire->id)->sum('change')]);
        $this->refused('gear_hires.nothing_came', fn () => Hires::undoBack($hire, $this->by));

        // Billed again, then the sale goes from the common page: the same.
        Hires::comeBack($hire, [], true, '2026-12-28', null, $this->key(), $this->by);
        HireMoney::bill($hire, $this->form(), $this->by);
        $this->assertSame([0, 0], [$this->owed(), $this->balance('2140')]);
        Vouchers::reverse($hire->fresh()->bill, 'ভুল করে বিল করা হয়েছে', $this->by);
        $this->assertSame(GearHire::OUT, $hire->fresh()->state);
        $this->assertSame([-100000, -500000], [$this->owed(), $this->balance('2140')]);
        $this->assertBooks();

        // The paper of the settled deposit alone: held again, the bill is owed, and it can be settled once more.
        HireMoney::bill($hire, $this->form(), $this->by);
        $paper = Voucher::query()->where('voucher_type', 'gear_deposit_back')->where('status', Voucher::POSTED)->sole();
        $in = Voucher::query()->where('voucher_type', 'gear_deposit')->sole();

        try {
            Vouchers::reverse($in, 'ভুল জামানত লেখা', $this->by);
            $this->fail('A deposit that was settled was taken back.');
        } catch (VoucherException $e) {
            $this->assertSame('hire_deposit_used', $e->codeKey);
        }

        Vouchers::reverse($paper, 'ফেরত নেননি এখনো', $this->by);
        $money = HireMoney::figures($hire->fresh());
        $this->assertSame([420000, 500000], [$money['due'], $money['deposit']]);
        $this->assertContains((string) $hire->id, HireList::query($this->centre, 'give')->pluck('id')->all());
        $this->assertBooks();
        HireMoney::settleDeposit($hire, null, $this->by);
        $this->refused('gear_hires.no_deposit', fn () => HireMoney::settleDeposit($hire, null, $this->by));
        $this->assertSame([0, 0], [$this->owed(), $this->balance('2140')]);
        $this->assertBooks();
    }

    public function test_less_goes_than_was_promised(): void
    {
        $hire = $this->hire(['out_on' => '2026-12-29', 'back_on' => '2026-12-31', 'discount_type' => 'amount', 'discount_value' => '500', 'amount' => '4700']);
        [$chair, $table] = [$this->lineOf($hire, $this->chair), $this->lineOf($hire, $this->table)];
        $this->refused('gear_hires.more_than_promised', fn () => Hires::giveOut($hire, [$chair => 201], '2026-12-29', $this->by));
        $this->refused('gear_hires.nothing_goes', fn () => Hires::giveOut($hire, [$chair => 0, $table => 0], '2026-12-29', $this->by));
        Hires::giveOut($hire, [$chair => 100, $table => 0], '2026-12-29', $this->by);
        $this->assertSame([140000, 50000, 90000], [$hire->goods_paisa, $hire->discount_paisa, $hire->total_paisa]);
        $this->assertSame([380000, 500], [HireMoney::figures($hire)['over'], Gears::free($this->centre, '2026-12-30', '2026-12-30')[(string) $this->chair->id]]);
        // Out: only the day back, the days and the note.
        Hires::change($hire, ['back_on' => '2027-01-02', 'days' => 4, 'note' => 'বাড়ল', 'lines' => []], $this->by);
        $this->assertSame([280000, 100, 'বাড়ল'], [$hire->goods_paisa, $hire->lines()->first()->out_qty, $hire->note]);
        Hires::undoOut($hire, $this->by);
        $this->assertSame([GearHire::PROMISED, 1040000, 50000], [$hire->state, $hire->goods_paisa, $hire->discount_paisa]);

        // Over: given back once, though the form came twice.
        Hires::giveOut($hire, [$chair => 50, $table => 0], '2026-12-29', $this->by);
        Hires::comeBack($hire, [], true, '2026-12-29', null, $this->key(), $this->by);
        HireMoney::bill($hire, $this->form(), $this->by);
        $form = $this->key();
        HireMoney::settleOver($hire, 380000, false, null, $this->by, $form);
        HireMoney::settleOver($hire, 380000, false, null, $this->by, $form);
        $this->assertSame([0, 0], [$this->owed(), HireMoney::figures($hire->fresh())['over']]);
        $this->assertBooks();
    }

    public function test_called_off_before_it_goes(): void
    {
        $hire = $this->hire(['amount' => '2000', 'deposit' => '3000']);
        $cash = $this->balance('1010');
        $this->refused('gear_hires.keep_over', fn () => HireMoney::callOff($hire, $this->form(['reason' => 'হচ্ছে না', 'keep_paisa' => 200001]), $this->by));
        HireMoney::callOff($hire, $this->form(['reason' => 'হচ্ছে না', 'keep_paisa' => 50000, 'back_paisa' => 100000]), $this->by);
        $money = HireMoney::figures($hire->fresh());
        $this->assertSame([0, 50000, 100000, 50000, 0], [$money['total'], $money['kept'], $money['back'], $money['over'], $money['deposit']]);
        // The deposit went back whole.
        $this->assertSame([$cash - 400000, -50000, 0, -50000], [$this->balance('1010'), $this->balance('4090'), $this->balance('2140'), $this->owed()]);
        $this->assertSame(600, Gears::free($this->centre, '2027-01-10', '2027-01-12')[(string) $this->chair->id]);
        $this->assertSame([(string) $hire->id], HireList::query($this->centre, 'give')->pluck('id')->all());
        $this->assertBooks();
        $this->refused('gear_hires.cancelled', fn () => HireMoney::take($hire, $this->form(['amount' => '1']), $this->by));

        // Papers taken back on the common page.
        $paid = Voucher::query()->where('voucher_type', 'collection')->sole();

        try {
            Vouchers::reverse($paid, 'ভুল টাকা লেখা', $this->by);
            $this->fail('Money that was given back was taken off again.');
        } catch (VoucherException) {
            $this->assertBooks();
        }

        Vouchers::reverse(Voucher::query()->where('voucher_type', 'income')->sole(), 'রাখা হবে না', $this->by);
        $this->assertSame([100000, 0], [HireMoney::figures($hire->fresh())['over'], $this->balance('4090')]);
        HireMoney::settleOver($hire, 100000, true, null, $this->by, $this->key());
        $this->assertSame([0, -100000], [$this->owed(), $this->balance('4090')]);
        $this->assertBooks();
        $this->refused('gear_hires.state', fn () => HireMoney::callOff($this->gone(), $this->form(['reason' => 'হচ্ছে না']), $this->by));
    }

    public function test_money_of_a_hire_never_pays_another_sale_and_vat_is_told_before(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->centre->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $this->centre->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => false]] + (array) $this->centre->fresh()->settings])->save();
        $one = $this->gone(['amount' => '1000', 'carry_paisa' => 33333, 'discount_type' => 'amount', 'discount_value' => '77.77']);
        $two = $this->gone(['lines' => [(string) $this->pandal->id => ['qty' => 1, 'rent_by' => 'hire']]]);
        Hires::comeBack($two, [], true, '2026-12-28', null, $this->key(), $this->by);
        HireMoney::bill($two, $this->form(), $this->by);
        $this->assertSame([1380000, 100000], [HireMoney::figures($two->fresh())['due'], HireMoney::figures($one)['paid']]);
        SalesService::createCollection($this->centre, ['party_id' => (string) $this->hasan->id, 'voucher_date' => '2026-12-29', 'payments' => [['account_id' => $this->cash, 'amount' => '800']]], $this->by);
        $this->assertSame(1300000, HireMoney::figures($two->fresh())['due']);

        Hires::comeBack($one, [], true, '2026-12-28', null, $this->key(), $this->by);
        $told = HireMoney::figures($one);
        $this->assertGreaterThan(0, $told['vat']);
        HireMoney::bill($one, $this->form(['amount' => Money::toTaka($told['due'])]), $this->by);
        $after = HireMoney::figures($one->fresh());
        $this->assertSame([$told['total'], $told['vat'], 0], [$after['total'], $after['vat'], $after['due']]);
        $this->assertBooks();
    }

    public function test_the_lists_the_morning_and_the_report(): void
    {
        $this->hire(['out_on' => '2027-01-02', 'back_on' => '2027-01-03']);
        $this->gone(['back_on' => '2027-01-02', 'lines' => [(string) $this->chair->id => ['qty' => 50, 'rent_by' => 'day']]]);
        $late = $this->gone(['lines' => [(string) $this->pandal->id => ['qty' => 2, 'rent_by' => 'hire'], (string) $this->table->id => ['qty' => 4, 'rent_by' => 'day']]]);
        $this->clock('2027-01-02 05:00');
        $this->assertSame(0, HireNews::run());
        $this->clock('2027-01-02 07:24');
        $this->assertSame([1, 0], [HireNews::run(), HireNews::run()]);
        $said = Notification::query()->where('type', 'gear_hire.day')->where('channel', Notification::IN_APP)->firstOrFail();
        $this->assertStringContainsString('আজ ১ জায়গায়', $said->body);
        $this->assertStringContainsString('১ জায়গা থেকে ফেরতে দেরি', $said->body);
        $this->assertStringNotContainsString('হাসান', $said->body.$said->title);
        $this->assertSame([1, 2, 1], array_map(fn (string $tab) => HireList::query($this->centre, $tab)->count(), ['promised', 'out', 'late']));
        $this->assertSame(5, $late->fresh()->load('lines')->lateDays());

        Hires::comeBack($late, [$this->lineOf($late, $this->table) => ['whole' => 3, 'broken' => 1], $this->lineOf($late, $this->pandal) => ['whole' => 2]], false, '2027-01-02', null, $this->key(), $this->by);
        $this->assertSame(0, HireList::query($this->centre, 'late')->count());
        $period = ReportPeriod::fromRequest(Request::create('/', 'GET', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-31']));
        $month = HireReport::report($this->centre, $period, 'month');
        $this->assertSame([['name' => '১২-২০২৬', 'times' => 2, 'pieces' => 56, 'rent' => 2400000 + 48000 + 50 * 700 * 7, 'broken' => 1, 'missing' => 0, 'damage' => 0]], $month['rows']);
        $by = HireReport::report($this->centre, $period, 'gear');
        $this->assertSame([3, 2], [count($by['rows']), $by['sums']['times']]);
        $all = HireList::ofParty($this->centre, $this->hasan);
        $this->assertSame([3, 0], [$all['hires']->count(), $all['due']]);
    }

    public function test_a_closed_account_forgets_the_words(): void
    {
        $hire = $this->hire(['place' => 'মাঠ', 'note' => 'ফোন দিন', 'carry_words' => 'ভ্যান']);
        DB::table('businesses')->where('id', $this->centre->id)->update(['status' => 'closed']);
        Hires::forget($this->by);
        Gears::forget($this->by);
        $row = DB::table('gear_hires')->where('id', $hire->id)->first();
        $this->assertSame([null, null, null, 520000], [$row->place, $row->note, $row->carry_words, (int) $row->total_paisa]);
    }

    public function test_the_demo_three_times(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);

        foreach ([1, 2, 3] as $time) {
            $time === 3 && DB::statement('truncate event_gear_uses, event_gear_counts, gear_hire_backs, gear_hire_lines, gear_hires, event_gears');
            $this->seed(CateringDemoSeeder::class);
            $demo = CateringDemoSeeder::business();
            $time < 3 && $this->assertEqualsCanonicalizing(['promised', 'out', 'back', 'cancelled'], Hires::query($demo)->pluck('state')->all());
            $this->assertSame(1, DB::table('vouchers')->where('business_id', $demo->id)->where('voucher_type', 'gear_deposit_back')->count(), "run $time");
        }
    }

    public function test_the_profit_counts_a_hire_by_the_day_it_went_out_or_was_called_off(): void
    {
        $hires = fn (string $from, string $to) => ProfitBook::report($this->centre, ReportPeriod::make('custom', $from, $to), 'hires')['whole']['hires'];
        // Money kept of one that was to go out in January: it is of today.
        $off = $this->hire(['amount' => '1000']);
        HireMoney::callOff($off, $this->form(['reason' => 'বৃষ্টি', 'keep_paisa' => 40000, 'back_paisa' => 60000]), $this->by);
        $this->assertSame([40000, 0], [$hires('2026-12-29', '2026-12-29'), $hires('2026-12-01', '2026-12-28')]);
        // Written three days later: it went out on the 26th, as the report of things lent says too.
        $hire = $this->gone();
        $this->assertSame('2026-12-26', $hire->operation->fresh()->starts_on->toDateString());
        Hires::comeBack($hire, [], true, '2026-12-28', null, $this->key(), $this->by);
        HireMoney::bill($hire, $this->form(), $this->by);
        $this->assertSame([40000, 520000], [$hires('2026-12-27', '2026-12-29'), $hires('2026-12-26', '2026-12-26')]);
    }

    public function test_a_hire_and_an_event_that_come_out_even_are_still_on_the_lists(): void
    {
        // He owes 5,200 for chairs, and 5,200 of an event that was called off is still here: together nothing.
        $hire = $this->gone();
        Hires::comeBack($hire, [], true, '2026-12-28', null, $this->key(), $this->by);
        HireMoney::bill($hire, $this->form(), $this->by);
        $event = $this->booking();
        EventMoney::take($event, $this->form(['amount' => '5200']), $this->by);
        EventMoney::callOff($event->fresh(), $this->form(['reason' => 'বৃষ্টি', 'keep_paisa' => 0, 'back_paisa' => 0]), $this->by);
        $this->assertSame(0, $this->owed());
        $this->assertSame([(string) $hire->id], HireList::query($this->centre, 'owes')->pluck('id')->map(strval(...))->all());
        $this->assertSame(520000, EventDues::board($this->centre, 'back')['sum']);
    }

    public function test_fewer_days_than_it_is_away_are_a_lower_price(): void
    {
        $lines = [(string) $this->chair->id => ['qty' => 1, 'rent_by' => 'day']];
        $this->refused('gear_hires.days_right', fn () => $this->hire(['own_price' => false, 'days' => 1]));
        $this->assertSame(3, $this->hire(['own_price' => false, 'days' => 3, 'lines' => $lines])->days);
        // Agreed by who may: who may not changes the rest, but gives no day more away.
        $cheap = $this->hire(['days' => 1, 'lines' => $lines]);
        $to = fn (int $days, string $back) => Hires::change($cheap, ['out_on' => '2027-01-10', 'back_on' => $back, 'days' => $days, 'lines' => $lines], $this->by)->days;
        $this->assertSame(1, $to(1, '2027-01-12'));
        $this->refused('gear_hires.days_right', fn () => $to(1, '2027-01-13'));
        $this->assertSame(2, $to(2, '2027-01-13'));
    }
}
