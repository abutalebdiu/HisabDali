<?php

namespace App\Modules\ChamberPlaces\Tests;

use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberIncome\Support\IncomeBook;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPlaces\Support\PlaceBook;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M76.04 What the review of batch 45 found or feared: several chambers of a doctor. Added by hand (batch 45). */
class PlacesReviewTest extends TestCase
{
    use PlaceSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (ChamberException $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    private function give(string $day, array $more = []): ChamberSerial
    {
        return Serials::give($this->chamber, $more + ['day' => $day, 'kind' => 'new', 'sure' => true, 'form_key' => (string) Str::uuid()], $this->by());
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    /** @return array<string, list<int>> line => figures by column */
    private function book(string $from, string $until): array
    {
        return collect(PlaceBook::of($this->chamber, $from, $until)['lines'])->keyBy('key')->map(fn (array $l) => array_values($l['values']))->all();
    }

    /** The columns are the whole, and the whole is the ledger. */
    private function agrees(string $from, string $until): void
    {
        $book = $this->book($from, $until);
        $all = IncomeBook::total(IncomeBook::days($this->chamber, $from, $until));

        foreach (['patients', 'fees', 'less', 'income', 'costs', 'pay', 'left'] as $k) {
            $this->assertSame($all[$k], array_sum($book[$k] ?? [0]), $k);
        }

        $sum = fn (string $type, string $what) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->chamber->getKey())->where('a.account_type', $type)->whereBetween('l.entry_date', [$from, $until])->sum(DB::raw($what));
        $this->assertSame($sum('income', 'l.credit - l.debit'), $all['fees'] + $all['income']);
    }

    public function test_a_fee_from_before_the_split_taken_back_in_the_next_month(): void
    {
        $this->at('2026-12-31 18:00');
        $old = $this->took($this->serial('new', 'done', '2026-12-31'), 400, ['day' => '2026-12-31']);
        $keep = $this->took($this->serial('new', 'done', '2026-12-31'), 300, ['day' => '2026-12-31']);
        $this->at('2027-01-12 18:00');
        $this->split();
        $this->assertSame([70000, 0], $this->book('2026-12-01', '2026-12-31')['fees']);
        VisitFees::undo($old, 'wrong_sum', $this->by());
        // It goes back on its own day, at the first chamber.
        $this->assertSame([30000, 0], $this->book('2026-12-01', '2026-12-31')['fees']);
        // December is shut: January gives it back, at the first chamber too.
        $this->chamber->forceFill(['lock_date' => '2026-12-31'])->save();
        VisitFees::undo($keep, 'wrong_sum', $this->by());
        $this->assertSame([30000, 0], $this->book('2026-12-01', '2026-12-31')['fees']);
        $january = $this->book('2027-01-01', '2027-01-31');
        $this->assertSame([[-30000, 0], [-30000, 0]], [$january['fees'], $january['gone']]);
        $this->agrees('2026-12-01', '2026-12-31');
        $this->agrees('2027-01-01', '2027-01-31');
        $this->agrees('2026-12-01', '2027-01-31');
    }

    public function test_a_closed_chamber_can_still_be_settled(): void
    {
        $this->split();
        $r = (string) $this->road->getKey();
        $serial = Serials::step($this->give('2027-01-12', ['place' => $r]), 'done', $this->by());
        $other = $this->took(Serials::step($this->give('2027-01-12', ['place' => $r]), 'done', $this->by()), 500);
        $staff = Staff::add($this->chamber, ['name' => 'সহকারী এক', 'post' => 'chamber_assistant', 'from' => '2026-01-01', 'monthly' => 600000, 'rate_from' => '2026-01-01', 'place' => $r], $this->by());
        Wages::write($this->chamber, '2026-12', [(string) $staff->getKey() => ['seen' => 600000]], ['day' => '2026-12-31', 'key' => (string) Str::uuid()], $this->by());
        Places::close($this->road);

        // What was owed is given, what was not taken is taken, what was wrong goes back: all of it at the closed chamber.
        Pays::pay($this->chamber, [(string) $staff->getKey() => 600000], ['account_id' => $this->till(), 'day' => '2027-01-12', 'key' => (string) Str::uuid()], $this->by());
        $this->took($serial, 700);
        VisitFees::undo($other, 'wrong_sum', $this->by());
        $book = $this->book('2027-01-01', '2027-01-31');
        $this->assertSame([[0, 70000], [0, 600000]], [$book['fees'], $book['pay']]);
        $this->agrees('2027-01-01', '2027-01-31');
        Pays::undo(MosquePayment::query()->firstOrFail(), 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertArrayNotHasKey('pay', $this->book('2027-01-01', '2027-01-31'));
        $this->agrees('2027-01-01', '2027-01-31');
    }

    public function test_one_paper_with_a_line_for_each_chamber(): void
    {
        $this->split();
        $rent = (string) SystemAccounts::ensure($this->chamber, '5100')->getKey();
        $line = fn (?string $operation, int $taka) => ['account_id' => $rent, 'amount_paisa' => $taka * 100, 'operation_id' => $operation, 'description' => null];
        $voucher = CategoryVouchers::record($this->chamber, 'expense', ['voucher_date' => '2027-01-12', 'notes' => null, 'party_id' => null, 'operation_id' => null, 'asset_id' => null,
            'lines' => [$line($this->road->operation_id, 900), $line($this->bazar->operation_id, 400), $line(null, 100)], 'payments' => [['account_id' => $this->till(), 'amount_paisa' => 140000]]], $this->by());
        $this->assertSame([40000, 90000, 10000], $this->book('2027-01-01', '2027-01-31')['costs']);
        $this->agrees('2027-01-01', '2027-01-31');
        Vouchers::reverse($voucher, 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertSame([0, 0], $this->book('2027-01-01', '2027-01-31')['costs']);
    }

    public function test_the_common_pages_know_the_operation_of_a_chamber(): void
    {
        $this->split();
        $cost = CategoryVouchers::record($this->chamber, 'expense', ['voucher_date' => '2027-01-12', 'notes' => null, 'party_id' => null, 'operation_id' => $this->road->operation_id, 'asset_id' => null,
            'lines' => [['account_id' => (string) SystemAccounts::ensure($this->chamber, '5100')->getKey(), 'amount_paisa' => 90000, 'description' => null]], 'payments' => [['account_id' => $this->till(), 'amount_paisa' => 90000]]], $this->by());
        $fee = $this->took(Serials::step($this->give('2027-01-12', ['place' => (string) $this->road->getKey()]), 'done', $this->by()), 500);
        $this->whole($this->get(route('panel.expenses.show', $cost)))->assertSee('রোড');
        $this->whole($this->get(route('panel.expenses.index', ['operation' => $this->road->operation_id])))->assertSee('৳৯০০.০০');
        $this->whole($this->get(route('panel.expenses.index', ['operation' => $this->bazar->operation_id])))->assertDontSee('৳৯০০.০০');

        foreach ([$cost->getKey(), $fee->voucher_id] as $id) {
            $this->get(route('panel.vouchers.show', $id))->assertOk();
        }

        foreach (['panel.vouchers.index', 'panel.reports.index', 'panel.incomes.create', 'panel.expenses.create'] as $route) {
            $this->get(route($route))->assertOk();
        }

        // Closed: a cost that comes late is refused in the form, and the page of the old one still opens.
        Places::close($this->road);
        $form = ['voucher_date' => '2027-01-12', 'operation_id' => $this->road->operation_id, 'lines' => [['account_id' => (string) SystemAccounts::ensure($this->chamber, '5100')->getKey(), 'amount' => '100']], 'paid_in_full' => 1, 'full_account_id' => $this->till()];
        $this->from(route('panel.expenses.create'))->post(route('panel.expenses.store'), $form)->assertSessionHas('error');
        $this->assertSame(90000, $this->book('2027-01-01', '2027-01-31')['costs'][1]);
        $this->post(route('panel.expenses.store'), ['operation_id' => $this->bazar->operation_id] + $form)->assertSessionHasNoErrors();
        $this->get(route('panel.expenses.create'))->assertOk();
        $this->get(route('panel.expenses.show', $cost))->assertOk()->assertSee('রোড');
    }

    public function test_hours_that_end_today_do_not_hold_up_the_closing(): void
    {
        $this->split();
        $sitting = $this->sits($this->road, ['tue', 'thu'], '17:00', '21:00');
        // From today on is the earliest that the page takes.
        $this->post(route('panel.chamber_hours.stop', $sitting), ['last' => '2027-01-12'])->assertSessionHasNoErrors();
        Places::close($this->road);
        $this->assertFalse(Places::find($this->chamber, (string) $this->road->getKey())->isActive());
        // Nobody is sent to a chamber that is closed, and nothing is given there any more.
        $this->assertNull(Places::now($this->chamber));
        $this->get(route('panel.chamber_serials.index'))->assertOk()->assertSee('name="place" value="'.$this->bazar->getKey().'"', false)->assertDontSee('ওখানে যান');
        $this->refused('shut', fn () => $this->give('2027-01-12', ['place' => (string) $this->road->getKey()]));
        $this->assertSame((string) $this->bazar->getKey(), $this->give('2027-01-12', ['place' => (string) $this->bazar->getKey()])->place_id);
    }

    public function test_nobody_is_called_back_to_a_closed_chamber(): void
    {
        $this->split();
        $r = (string) $this->road->getKey();
        $absent = Serials::step($this->give('2027-01-12', ['place' => $r]), 'absent', $this->by());
        $cancelled = Serials::cancel($this->give('2027-01-12', ['place' => $r]), 'other', $this->by());
        Places::close($this->road);
        $this->refused('shut', fn () => Serials::step($absent, 'waiting', $this->by()));
        $this->refused('shut', fn () => Serials::undo($cancelled, $this->by()));
        // At another chamber he is welcome.
        $this->refused('shut', fn () => Serials::move($absent, '2027-01-13', [], $this->by()));
        $this->assertSame((string) $this->bazar->getKey(), Serials::move($absent, '2027-01-13', ['place' => (string) $this->bazar->getKey()], $this->by())->place_id);
        Places::reopen($this->road);
        $this->assertSame('waiting', Serials::undo($cancelled, $this->by())->state);
    }

    public function test_another_time_on_one_day_at_the_chamber_that_was_chosen(): void
    {
        $this->split();
        [$b, $r] = [(string) $this->bazar->getKey(), (string) $this->road->getKey()];
        $bazar = $this->sits($this->bazar, ['tue', 'wed'], '17:00', '19:00');
        $moved = ['what' => 'moved', 'from' => '15:00', 'until' => '16:30'];
        // On Wednesday he sits only in the bazar: not the hours of the bazar when somebody chose the road.
        $this->post(route('panel.chamber_hours.off'), $moved + ['day' => '2027-01-13', 'place' => $r])->assertSessionHasErrors('day');
        $this->assertSame('17:00', Hours::on($this->chamber, '2027-01-13')->first()->from);
        // On Tuesday at both: the chamber says which.
        $this->sits($this->road, ['tue'], '10:00', '13:00');
        $this->post(route('panel.chamber_hours.off'), $moved + ['day' => '2027-01-19', 'place' => $b])->assertSessionHasNoErrors();
        $this->assertSame(['10:00', '15:00'], Hours::on($this->chamber, '2027-01-19')->pluck('from')->sort()->values()->all());
        $this->post(route('panel.chamber_hours.off'), $moved + ['day' => '2027-01-26'])->assertSessionHasErrors('sitting');
        $this->assertNotNull($bazar);
    }

    public function test_the_other_chamber_chosen_after_the_page_asked_for_the_hours(): void
    {
        $this->split();
        [$b, $r] = [(string) $this->bazar->getKey(), (string) $this->road->getKey()];
        $noon = $this->sits($this->bazar, ['wed'], '12:00', '14:00');
        $this->sits($this->bazar, ['wed'], '17:00', '19:00');
        $this->sits($this->road, ['wed'], '20:00', '22:00');
        $serial = $this->give('2027-01-12', ['place' => $b]);
        $url = route('panel.chamber_serials.move', $serial);
        $this->from(route('panel.chamber_serials.show', $serial))->post($url, ['what' => 'move', 'day' => '2027-01-13', 'place' => $b])->assertSessionHasErrors('sitting');
        // The page now has the hours of the bazar in it; he takes the road instead.
        $this->post($url, ['what' => 'move', 'day' => '2027-01-13', 'place' => $r, 'sitting' => (string) $noon->getKey()])->assertSessionHasNoErrors();
        $new = Serials::query($this->chamber)->where('day', '2027-01-13')->sole();
        $this->assertSame([$r, '20:00'], [$new->place_id, $new->from_time]);
        $this->post(route('panel.chamber_serials.move', $new), ['what' => 'move', 'day' => '2027-01-13', 'place' => $b, 'sitting' => (string) $noon->getKey()])->assertSessionHasNoErrors();
        $this->assertSame('12:00', Serials::query($this->chamber)->where('day', '2027-01-13')->where('place_id', $b)->sole()->from_time);
    }

    public function test_the_first_press_twice_and_from_two_phones(): void
    {
        $key = (string) Str::uuid();
        $form = ['now' => 'বাজার', 'name' => 'রোড', 'form_key' => $key];
        $this->post(route('panel.chamber_places.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.chamber_places.store'), $form)->assertSessionHasNoErrors();
        $this->assertCount(2, Places::all($this->chamber));
        // The same form open on a second phone: the name is there already, nothing is made.
        $this->post(route('panel.chamber_places.store'), ['form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('name');
        $this->assertCount(2, Places::all($this->chamber));
        $this->assertSame(2, DB::table('operations')->where('operation_type', 'chamber_place')->count());
    }

    public function test_a_doctor_with_one_chamber_pays_no_more_than_one_look(): void
    {
        $this->sits(null, ['tue'], '17:00', '21:00');

        foreach (range(1, 12) as $n) {
            $this->took($this->serial(), 500);
        }

        foreach (['chamber_serials.index', 'chamber_fees.index', 'chamber_income.index', 'chamber_fees.unpaid', 'chamber_pay.index'] as $page) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(route('panel.'.$page))->assertOk();
            $n = count(array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'chamber_places')));
            DB::disableQueryLog();
            $this->assertLessThanOrEqual(1, $n, $page);
        }
    }

    public function test_lists_of_two_chambers_do_not_ask_for_every_row(): void
    {
        $this->split();
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $fill = function (int $n) {
            foreach (range(1, $n) as $i) {
                $place = (string) ($i % 2 ? $this->bazar : $this->road)->getKey();
                $this->took(Serials::step($this->give('2027-01-12', ['place' => $place]), 'done', $this->by()), 500);
                Serials::step($this->give('2027-01-12', ['place' => $place]), 'done', $this->by());
            }
        };
        $urls = array_map(fn (string $p) => route('panel.'.$p, ['place' => 'all']), ['chamber_fees.index', 'chamber_fees.unpaid', 'chamber_income.index', 'chamber_serials.coming', 'chamber_serials.print']);
        $fill(2);
        array_map($count, $urls);
        $few = array_map($count, $urls);
        $fill(8);

        foreach (array_map($count, $urls) as $i => $n) {
            // One more may be the look at the budgets after new vouchers.
            $this->assertLessThanOrEqual($few[$i] + 1, $n, $urls[$i]);
        }
    }
}
