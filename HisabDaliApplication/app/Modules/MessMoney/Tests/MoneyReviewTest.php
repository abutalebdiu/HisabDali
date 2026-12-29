<?php

namespace App\Modules\MessMoney\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\Mess\Models\MessMember;
use App\Modules\MessMoney\Support\MessBooks;
use App\Modules\MessMoney\Support\MessCash;
use App\Modules\MessMoney\Support\MonthBook;
use App\Modules\MessMoney\Support\Months;
use App\Modules\MessMoney\Support\Ways;
use App\Modules\MessPeople\Support\Members;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M54.04, M54.05 Edges of a month: closed on its last day, late costs, who comes back. Added by hand (batch 33). */
class MoneyReviewTest extends TestCase
{
    use MoneySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    /** A month may be closed on the evening of its last day: his part must not be taken off twice. */
    public function test_a_month_closed_on_its_last_day_counts_once(): void
    {
        $this->messClock('2026-12-31 21:00');
        $this->give(['rafiq' => 1000_00], '2026-12-05');
        $this->spend('5110', 400_00, '2026-12-06');
        $this->assertSame(900_00, MessCash::now($this->mess, $this->mate['rafiq']));
        $this->close('2026-12');
        $this->assertSame(900_00, MessBooks::balance($this->mess, $this->mate['rafiq']));
        $this->assertSame(900_00, MessCash::now($this->mess, $this->mate['rafiq']));
        $this->assertSame(-100_00, MessCash::now($this->mess, $this->mate['karim']));
    }

    /** Who has no internet still has none when he comes back. */
    public function test_who_comes_back_stays_left_out(): void
    {
        $net = $this->messAccount('5150');
        Ways::save($this->mess, [$net => ['way' => 'equal', 'by_days' => false, 'out' => [(string) $this->mate['sohel']->getKey()]]]);
        Members::leave($this->mess, $this->mate['sohel'], '2026-12-05');
        $this->messClock('2027-01-10 11:00');
        $new = Members::back($this->mess, $this->mate['sohel']->refresh(), $this->messOwner, ['joined_on' => '2027-01-02']);
        $this->spend('5150', 900_00, '2027-01-05');
        $book = MonthBook::of($this->mess, '2027-01');
        $this->assertSame(0, $this->row($book, $new)['share']);
    }

    public function test_a_late_cost_of_an_older_month_waits_for_the_later_one(): void
    {
        $this->messClock('2027-01-03 11:00');
        $this->spend('5110', 400_00, '2026-12-06');
        $row = $this->close('2026-12');
        $this->spend('5110', 80_00, '2026-11-20');
        $this->assertTrue(Months::changed($this->mess, $row));
        $this->assertContains('after', array_column(Months::hurdles($this->mess, '2026-11', MonthBook::of($this->mess, '2026-11')), 'key'));
    }

    /** Saving the ways in January keeps the mark of who left in December, whose month is not closed yet. */
    public function test_saving_the_ways_keeps_who_left_before(): void
    {
        $net = $this->messAccount('5150');
        Ways::save($this->mess, [$net => ['way' => 'equal', 'by_days' => false, 'out' => [(string) $this->mate['sohel']->getKey(), (string) $this->mate['karim']->getKey()]]]);
        $this->spend('5150', 900_00, '2026-12-05');
        Members::leave($this->mess, $this->mate['sohel'], '2026-12-20');
        $this->messClock('2027-01-03 11:00');
        $page = $this->get('/panel/mess_ways')->assertOk();
        $this->assertSame([(string) $this->mate['karim']->getKey()], $page->viewData('rows')[$net]['out']);
        $this->post('/panel/mess_ways', ['_method' => 'PUT', 'ways' => [$net => ['way' => 'equal']]])->assertSessionHasNoErrors();
        $book = MonthBook::of($this->mess->refresh(), '2026-12');
        $this->assertSame([0, 300_00], [$this->row($book, $this->mate['sohel'])['share'], $this->row($book, $this->mate['karim'])['share']]);
    }

    /** The list of members, the paper of a handover and the rate say the same sum of one person, and together they are the cash. */
    public function test_every_page_says_the_same_sum(): void
    {
        \App\Modules\Ledger\Support\Posting::post($this->mess, '2026-11-01', ['1010' => ['credit' => 10000_00], '1030' => ['credit' => 5000_00], '3010' => ['debit' => 15000_00]], $this->mate['karim']);
        $this->give(['rafiq' => 1000_00], '2026-12-05');
        $this->spend('5110', 400_00, '2026-12-06');
        $rate = $this->row(MonthBook::of($this->mess, '2026-12'), $this->mate['rafiq'])['balance'];
        $this->assertSame(900_00, $rate);
        $this->assertSame($rate, Members::balances($this->mess)[$this->mate['rafiq']->party_id]);
        $sheet = \App\Modules\MessPeople\Support\Handover::now($this->mess);
        $this->assertSame($rate, collect($sheet['members'])->firstWhere('name', 'রফিক')['paisa']);
        $this->assertSame(array_sum(array_column($sheet['money'], 'book')), array_sum(array_column($sheet['members'], 'paisa')));
    }

    /** More was paid out than the books had: the new manager must see that it is below zero. */
    public function test_a_handover_shows_money_below_zero(): void
    {
        $this->spend('5100', 12000_00, '2026-12-06');
        $this->get(route('panel.mess_manager.hand', ['to' => (string) $this->mate['karim']->getKey()]))->assertOk()->assertSee(\App\Modules\Ledger\Support\Money::signed(-2000_00));
    }

    /** The year of the books is not closed while a month of the mess is open: its parts could never be written. */
    public function test_a_month_comes_before_the_end_of_the_year(): void
    {
        $this->messClock('2027-08-10 11:00');
        $this->spend('5110', 400_00, '2027-06-06');
        $year = \App\Modules\YearClose\Support\FiscalYear::of('2027-06-30', $this->mess);
        $must = fn () => \App\Modules\YearClose\Support\YearChecks::run($this->mess, $year)['must']['mess_months'];
        $this->assertSame([false, 1], [$must()['ok'], count($must()['names'])]);
        $this->mess->forceFill(['lock_date' => $year['ends_on']])->save();
        $this->assertContains('locked', array_column(Months::hurdles($this->mess, '2027-06', MonthBook::of($this->mess, '2027-06')), 'key'));
        $this->mess->forceFill(['lock_date' => null])->save();
        $this->close('2027-06');
        $this->assertTrue($must()['ok']);
    }

    /** Who left in the running month and has only his part to pay is on the form that takes the money. */
    public function test_who_left_with_a_part_to_pay_can_pay_it(): void
    {
        $this->spend('5110', 400_00, '2026-12-06');
        Members::leave($this->mess, $this->mate['sohel'], '2026-12-10');
        $this->assertSame(-100_00, MessCash::now($this->mess, $this->mate['sohel']));
        $this->get(route('panel.mess_money.give', ['member' => (string) $this->mate['sohel']->getKey()]))->assertOk()->assertSee('সোহেল');
        $this->get(route('panel.mess_members.index'))->assertOk()->assertSee(\App\Modules\Ledger\Support\Money::show(100_00));
    }

    /** Money given for the running month is not told as money to pay back: the page of a closed month says what the page of paying back offers. */
    public function test_a_closed_month_and_paying_back_name_one_sum(): void
    {
        $this->messClock('2027-01-10 11:00');
        $this->give(['rafiq' => 1000_00], '2026-12-05');
        $this->spend('5110', 400_00, '2026-12-06');
        $this->close('2026-12');
        $this->give(['rafiq' => 2000_00], '2027-01-02');
        $this->spend('5110', 1200_00, '2027-01-05');
        $now = MessCash::now($this->mess, $this->mate['rafiq']);
        $this->assertLessThan(2900_00, $now);
        $said = \App\Modules\MessMoney\Support\MemberAccount::said($now);
        $this->get(route('panel.mess_months.show', '2026-12'))->assertOk()->assertSee($said)->assertDontSee('৳২,৯০০');
        $this->get(route('panel.mess_money.back', ['member' => $this->mate['rafiq']->getKey()]))->assertOk()->assertSee($said);
    }
}
