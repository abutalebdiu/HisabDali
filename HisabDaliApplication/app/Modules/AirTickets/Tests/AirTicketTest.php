<?php

namespace App\Modules\AirTickets\Tests;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\AirTickets\Models\Airline;
use App\Modules\AirTickets\Models\AirTicket;
use App\Modules\AirTickets\Models\AirTicketEvent;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\AirTickets\Support\TicketBook;
use App\Modules\AirTickets\Support\TicketChanges;
use App\Modules\AirTickets\Support\TicketReport;
use App\Modules\AirTickets\Support\Tickets;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M44.04 Air tickets in the books: sold, void, given back, other days, and undoing each. Added by hand (batch 27). */
class AirTicketTest extends TestCase
{
    use RefreshDatabase;
    use TicketSetup;

    public function test_a_sale_puts_only_the_part_of_the_agency_into_income(): void
    {
        $data = ['payments' => [['account_id' => $this->cash(), 'amount' => '60000']]];
        $sale = $this->sell([['FATEMA BEGUM', 50000, 47000, '9971111111111'], ['ABDUL KARIM', 48000, 48500]], $data + ['below_ok' => true]);

        $this->assertMatchesRegularExpression('/^TT/', $sale->voucher->number);
        $this->assertSame(9800000, (int) $sale->voucher->total_paisa);
        $this->assertSame([60000, 38000], [$this->balance('1010'), $this->balance('1100', $this->rahim)]);
        $this->assertSame(-95500, $this->balance('2010', $this->portal));
        // What one earns does not hide what the other loses.
        $this->assertSame([-3000, 500], [$this->balance('4956'), $this->balance('5990')]);
        $this->assertSame([1, 2], $sale->tickets->pluck('no')->all());
        $this->assertSame([(string) $sale->id => 3800000], TicketBook::open($this->agency));
    }

    public function test_the_same_form_twice_is_one_sale(): void
    {
        $data = $this->sale([['FATEMA BEGUM', 50000, 47000]]);
        $one = Tickets::sell($this->agency, $this->rahim, $data, $this->me())['sale'];
        $two = Tickets::sell($this->agency, $this->rahim, $data, $this->me())['sale'];

        $this->assertTrue($one->is($two));
        $this->assertSame(1, AirTicketSale::query()->count());
        $this->assertSame(50000, $this->balance('1100', $this->rahim));
    }

    public function test_what_a_sale_refuses(): void
    {
        $this->assertSame('below_cost', $this->refused(fn () => $this->sell([['X Y', 100, 200]])));
        $this->assertSame('price', $this->refused(fn () => $this->sell([['X Y', 0, 200]])));
        $this->assertSame('cost', $this->refused(fn () => $this->sell([['X Y', 100, 0]])));
        $this->assertSame('name', $this->refused(fn () => $this->sell([['', 200, 100]])));
        $this->assertSame('number_taken', $this->refused(fn () => $this->sell([['A A', 200, 100, '123'], ['B B', 200, 100, '123']])));
        $this->sell([['A A', 200, 100, '123']]);
        $this->assertSame('number_taken', $this->refused(fn () => $this->sell([['B B', 200, 100, '123']])));
        $this->assertSame(1, AirTicketSale::query()->count());

        // Without a name in the books all of it is paid at once.
        try {
            $this->sell([['A A', 200, 100]], [], true);
            $this->fail('a walk-in may not owe');
        } catch (VoucherException $e) {
            $this->assertSame(__('air_tickets.errors.walk_in_pays'), $e->getMessage());
        }

        $this->sell([['A A', 200, 100]], ['auto_pay' => true, 'payments' => [['account_id' => $this->cash()]]], true);
        $this->assertSame(200, $this->balance('1010'));
    }

    public function test_a_traveller_an_airline_or_a_supplier_of_another_business_is_not_found(): void
    {
        $mine = $this->sale([['X Y', 200, 100]]);
        $mine['tickets'][0]['traveller_id'] = (string) $this->fatema->id;
        $agency = $this->agency;
        $other = $this->signInOwner('travel')['business'];

        foreach (['supplier', 'airline', 'traveller'] as $what) {
            $data = $mine;
            $what !== 'supplier' && $data['supplier_id'] = (string) $this->partyOf($other)->id;
            $what === 'traveller' && $data['airline_id'] = (string) Airline::create(['name' => 'Novoair'])->id;
            $this->assertSame($what, $this->refused(fn () => Tickets::sell($other, null, $data, $this->me())));
        }

        $this->assertNotSame((string) $agency->id, (string) $other->id);
        $this->assertSame(0, AirTicketSale::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_name_comes_from_the_passport_when_a_traveller_is_picked(): void
    {
        $data = $this->sale([['', 200, 100]]);
        $data['tickets'][0]['traveller_id'] = (string) $this->fatema->id;
        $sale = Tickets::sell($this->agency, $this->rahim, $data + ['group_id' => (string) $this->group->id], $this->me())['sale'];

        $this->assertSame('FATEMA BEGUM', $sale->tickets->first()->name);
        // Its income stands with the group, so the journey can be reckoned later.
        $this->assertDatabaseHas('ledger_lines', ['operation_id' => $this->group->operation_id, 'credit' => 10000]);
    }

    public function test_a_ticket_void_on_its_day_leaves_nothing_in_the_books(): void
    {
        $sale = $this->sell([['FATEMA BEGUM', 50000, 47000, '111']], ['payments' => [['account_id' => $this->cash(), 'amount' => '20000']]]);
        $back = Tickets::void($sale->tickets->first(), 'গ্রাহক যাবেন না বললেন', false, $this->me());

        $this->assertSame(2000000, $back);
        $this->assertSame([0, 0, 0, 0], [$this->balance('1010'), $this->balance('1100'), $this->balance('2010'), $this->balance('4956')]);
        $this->assertSame('void', AirTicket::query()->first()->state);
        $this->assertSame(['void'], AirTicketEvent::query()->pluck('kind')->all());
        $this->assertSame('not_standing', $this->refused(fn () => Tickets::void($sale->tickets->first(), 'আবার বাতিল করা হলো', false, $this->me())));
        // The number is free again.
        $this->sell([['FATEMA BEGUM', 50000, 47000, '111']]);
    }

    public function test_one_of_several_tickets_void_leaves_the_others(): void
    {
        $sale = $this->sell([['A A', 50000, 47000], ['B B', 30000, 28000]], ['payments' => [['account_id' => $this->cash(), 'amount' => '60000']]]);
        $old = $sale->voucher;
        $back = Tickets::void($sale->tickets->last(), 'একজন যাবেন না বললেন', false, $this->me());

        $this->assertSame(1000000, $back);
        $this->assertSame([50000, 0, -47000, -3000], [$this->balance('1010'), $this->balance('1100'), $this->balance('2010', $this->portal), $this->balance('4956')]);
        $this->assertSame(['issued', 'void'], $sale->tickets()->pluck('state')->all());
        $this->assertTrue($old->refresh()->isReversed());
        $this->assertSame(5000000, (int) $sale->refresh()->voucher->total_paisa);
        // And then the other one.
        Tickets::void($sale->tickets()->first(), 'অন্যজনও যাবেন না', false, $this->me());
        $this->assertSame([0, 0, 0], [$this->balance('1010'), $this->balance('2010'), $this->balance('4956')]);
    }

    public function test_after_its_day_a_ticket_is_taken_out_only_as_a_mistake(): void
    {
        $sale = $this->sell([['A A', 50000, 47000]]);
        $this->travelClock('2026-12-24 09:00');

        $this->assertSame('void_day', $this->refused(fn () => Tickets::void($sale->tickets->first(), 'গ্রাহক যাবেন না বললেন', false, $this->me())));
        Tickets::void($sale->tickets->first(), 'ভুল গ্রাহকের নামে লেখা', true, $this->me());
        $this->assertSame([0, 0], [$this->balance('1100'), $this->balance('2010')]);
    }

    /** The airline gives back 40,000 of 47,000, the agency keeps 1,000 and gives 3,000 it had earned: the customer gets 42,000 of his 50,000. */
    public function test_a_refund_balances_line_by_line(): void
    {
        $sale = $this->sell([['A A', 50000, 47000]], ['payments' => [['account_id' => $this->cash(), 'amount' => '45000']]]);
        $ticket = $sale->tickets->first();
        $this->travelClock('2026-12-26 09:00');
        $event = TicketChanges::refund($ticket, $this->refundData(40000, 1000, 3000, 37000), $this->me());

        $this->assertMatchesRegularExpression('/^TU/', $event->voucher->number);
        $this->assertSame([4200000, 3700000], [(int) $event->voucher->total_paisa, (int) $event->voucher->paid_paisa]);
        // 5,000 were owed; the rest of what he gets settles them.
        $this->assertSame([8000, 0], [$this->balance('1010'), $this->balance('1100', $this->rahim)]);
        $this->assertSame([-7000, 0, -1000, 0], [$this->balance('2010', $this->portal), $this->balance('4956'), $this->balance('4959'), $this->balance('5990')]);
        $this->assertSame('refunded', $ticket->refresh()->state);
        $this->assertSame(100000, TicketChanges::sums($ticket)['profit']);

        // Undone from the page of the voucher.
        Vouchers::reverse($event->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->me());
        $this->assertSame('issued', $ticket->refresh()->state);
        $this->assertNotNull($event->refresh()->undone_at);
        $this->assertSame([-47000, -3000, 0], [$this->balance('2010', $this->portal), $this->balance('4956'), $this->balance('4959')]);
    }

    public function test_more_than_was_earned_becomes_a_loss_and_a_part_can_come_back_twice(): void
    {
        $ticket = $this->sell([['A A', 50000, 47000]])->tickets->first();
        TicketChanges::refund($ticket, $this->refundData(10000, 0, 2000, 0, ['part' => true]), $this->me());
        $this->assertSame('part', $ticket->refresh()->state);
        $this->assertSame([38000, -1000, 0], [$this->balance('1100', $this->rahim), $this->balance('4956'), $this->balance('5990')]);

        $second = TicketChanges::refund($ticket, $this->refundData(5000, 0, 1500), $this->me());
        $this->assertSame([31500, 0, 500], [$this->balance('1100', $this->rahim), $this->balance('4956'), $this->balance('5990')]);
        $this->assertSame('refunded', $ticket->refresh()->state);

        // Only the last can be taken back, and then the state is as before.
        $first = $ticket->events()->first();
        $this->assertSame('later_first', $this->refused(fn () => TicketChanges::mayUndo($first)));
        TicketChanges::undo($second, 'দ্বিতীয়টা ভুল লেখা ছিল', $this->me());
        $this->assertSame('part', $ticket->refresh()->state);
        $this->assertSame(0, $this->balance('5990'));
    }

    public function test_what_a_refund_refuses(): void
    {
        $sale = $this->sell([['A A', 50000, 47000]], ['auto_pay' => true, 'payments' => [['account_id' => $this->cash()]]], true);
        $ticket = $sale->tickets->first();
        $try = fn (array $data) => $this->refused(fn () => TicketChanges::refund($ticket, $data, $this->me()));

        $this->assertSame('nothing_back', $try($this->refundData(0)));
        $this->assertSame('charge_over', $try($this->refundData(1000, 2000)));
        $this->assertSame('airline_over', $try($this->refundData(47001)));
        $this->assertSame('customer_over', $try($this->refundData(47000, 0, 3001)));
        $this->assertSame('money_over', $try($this->refundData(1000, 0, 0, 1001)));
        // Nobody to keep the rest for.
        $this->assertSame('walk_in_back', $try($this->refundData(1000)));
        $this->assertSame(0, AirTicketEvent::query()->count());

        // Nothing for the customer: the charge takes all of it.
        TicketChanges::refund($ticket, $this->refundData(500, 500), $this->me());
        $this->assertSame([-500, -46500], [$this->balance('4959'), $this->balance('2010', $this->portal)]);
    }

    public function test_other_days_with_a_fee_and_without(): void
    {
        $sale = $this->sell([['A A', 50000, 47000, '111']]);
        $ticket = $sale->tickets->first();
        $done = TicketChanges::change($ticket, $this->changeData(3000, 3500, ['ticket_number' => '222', 'payments' => [['account_id' => $this->cash(), 'amount' => '1000']]]), $this->me());

        $this->assertSame(['2027-01-05', '2027-01-20', '222'], [$ticket->refresh()->departs_on->toDateString(), $ticket->returns_on->toDateString(), $ticket->ticket_number]);
        $this->assertSame([52500, -50000, -3500], [$this->balance('1100', $this->rahim), $this->balance('2010', $this->portal), $this->balance('4956')]);
        $this->assertSame([(string) $sale->id => 5250000], TicketBook::open($this->agency));

        // Without a fee: no voucher.
        $free = TicketChanges::change($ticket, $this->changeData(0, 0, ['departs_on' => '2027-01-06']), $this->me())['event'];
        $this->assertNull($free->voucher_id);
        $this->assertSame('nothing_changed', $this->refused(fn () => TicketChanges::change($ticket->refresh(), $this->changeData(0, 0, ['departs_on' => '2027-01-06']), $this->me())));
        $this->assertSame('below_cost', $this->refused(fn () => TicketChanges::change($ticket, $this->changeData(500, 0), $this->me())));

        // The sale cannot go while these stand; the last goes first.
        $this->assertSame('events_first', $this->refused(fn () => Tickets::void($ticket, 'গ্রাহক যাবেন না বললেন', false, $this->me())));
        TicketChanges::undo($free, 'তারিখ আগেরটাই থাকবে', $this->me());
        $this->assertSame('2027-01-05', $ticket->refresh()->departs_on->toDateString());
        TicketChanges::undo($done['event'], 'তারিখ আগেরটাই থাকবে', $this->me());
        $this->assertSame(['2026-12-28', '111'], [$ticket->refresh()->departs_on->toDateString(), $ticket->ticket_number]);
        $this->assertSame([50000, -47000, -3000], [$this->balance('1100', $this->rahim), $this->balance('2010', $this->portal), $this->balance('4956')]);
        $this->assertSame('undone_already', $this->refused(fn () => TicketChanges::undo($free, 'তারিখ আগেরটাই থাকবে', $this->me())));
    }

    /** The agency pays the fee itself: a loss, and nothing for the customer. */
    public function test_a_fee_the_customer_does_not_pay(): void
    {
        $ticket = $this->sell([['A A', 50000, 47000]])->tickets->first();
        TicketChanges::change($ticket, $this->changeData(700, 0, ['below_ok' => true]), $this->me());

        $this->assertSame([50000, -47700, 700, -3000], [$this->balance('1100', $this->rahim), $this->balance('2010', $this->portal), $this->balance('5990'), $this->balance('4956')]);
    }

    public function test_the_voucher_of_a_sale_reversed_from_the_books_makes_the_tickets_void(): void
    {
        $sale = $this->sell([['A A', 50000, 47000], ['B B', 50000, 47000]]);
        $event = TicketChanges::refund($sale->tickets->first(), $this->refundData(40000), $this->me());

        try {
            Vouchers::reverse($sale->voucher, 'পুরোটা ভুল লেখা হয়েছিল', $this->me());
            $this->fail('a refund hangs on it');
        } catch (VoucherException $e) {
            $this->assertSame(__('air_tickets.errors.events_first'), $e->getMessage());
        }

        $this->assertSame('others_first', $this->refused(fn () => Tickets::void($sale->tickets->last(), 'একজন যাবেন না বললেন', false, $this->me())));
        Vouchers::reverse($event->voucher, 'ফেরতটা ভুল লেখা ছিল', $this->me());
        Vouchers::reverse($sale->voucher->refresh(), 'পুরোটা ভুল লেখা হয়েছিল', $this->me());
        $this->assertSame(['void', 'void'], $sale->tickets()->pluck('state')->all());
        $this->assertSame([0, 0], [$this->balance('1100'), $this->balance('2010')]);
    }

    public function test_the_account_with_a_supplier_and_the_dues_of_a_customer_follow_the_books(): void
    {
        $one = $this->sell([['A A', 50000, 47000, '111']]);
        $two = $this->sell([['B B', 30000, 28000, '222']]);
        TicketChanges::refund($two->tickets->first(), $this->refundData(20000), $this->me());
        PurchaseBook::payment($this->agency, ['party_id' => (string) $this->portal->id, 'voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->cash(), 'amount' => '60000']]], $this->me());

        $account = TicketBook::account($this->agency, (string) $this->portal->id, '2026-12-01', '2026-12-31');
        // Paid ahead: 5,000 lie with the portal.
        $this->assertSame(['before' => 0, 'tickets' => 7500000, 'back' => 2000000, 'paid' => 6000000, 'other' => 0, 'after' => -500000], $account);
        $this->assertSame(-500000, Suppliers::owed($this->agency, (string) $this->portal->id));
        $this->assertSame(['before' => -500000, 'tickets' => 0, 'back' => 0, 'paid' => 0, 'other' => 0, 'after' => -500000], TicketBook::account($this->agency, (string) $this->portal->id, '2027-01-01', '2027-01-31'));

        // Dr 80,000 Cr 20,000: a collection settles the oldest first.
        SalesService::createCollection($this->agency, ['party_id' => (string) $this->rahim->id, 'voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->cash(), 'amount' => '30000']]], $this->me());
        $this->assertSame([(string) $two->id => 3000000], TicketBook::open($this->agency));
        $this->assertArrayNotHasKey((string) $one->id, TicketBook::open($this->agency));
    }

    /** One query for the lists, the same answer as the list of dues. */
    public function test_what_is_owed_for_tickets_agrees_with_the_list_of_dues(): void
    {
        $other = $this->travelCustomer('সুমন মিয়া');
        $collect = fn ($party, string $taka) => SalesService::createCollection($this->agency, ['party_id' => (string) $party->id, 'voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->cash(), 'amount' => $taka]]], $this->me());
        // One after the other, so "the oldest" is clear: money before anything is owed, tickets, money, other days, a void sale and a refund.
        $this->travelClock('2026-12-23 11:01');
        $collect($this->rahim, '7000');
        $this->travelClock('2026-12-23 11:02');
        $one = $this->sell([['A A', 50000, 47000]], ['issued_on' => '2026-12-20']);
        $this->travelClock('2026-12-23 11:03');
        $two = $this->sell([['B B', 30000, 28000]]);
        $this->travelClock('2026-12-23 11:04');
        TicketChanges::change($one->tickets->first(), $this->changeData(500, 900), $this->me());
        $this->travelClock('2026-12-23 11:05');
        $collect($this->rahim, '45000');
        $this->travelClock('2026-12-23 11:06');
        Tickets::void($this->sell([['C C', 9000, 8000]])->tickets->first(), 'গ্রাহক যাবেন না বললেন', false, $this->me());
        $this->travelClock('2026-12-23 11:07');
        $theirs = Tickets::sell($this->agency, $other, $this->sale([['D D', 20000, 19000]]), $this->me())['sale'];
        $this->travelClock('2026-12-23 11:08');
        TicketChanges::refund($theirs->tickets->first(), $this->refundData(5000), $this->me());

        $dues = collect(DuesBook::rows((string) $this->agency->id, '2026-12-23'))->where('group', 'customer')->flatMap(fn ($r) => $r['items'])->mapWithKeys(fn ($i) => [$i['voucher_id'] => $i['amount']])->sortKeys()->all();
        $changed = (string) AirTicketEvent::query()->where('kind', 'change')->value('voucher_id');
        $mine = TicketBook::open($this->agency);

        $this->assertSame(($dues[(string) $one->voucher_id] ?? 0) + ($dues[$changed] ?? 0), $mine[(string) $one->id] ?? 0);
        $this->assertSame($dues[(string) $two->voucher_id] ?? 0, $mine[(string) $two->id] ?? 0);
        $this->assertSame([(string) $theirs->id => 1500000], TicketBook::open($this->agency, [(string) $other->id]));
        $this->assertSame(array_sum($dues), array_sum($mine));
    }

    public function test_the_report_says_what_the_books_say(): void
    {
        $one = $this->sell([['A A', 50000, 47000], ['B B', 40000, 41000]], ['below_ok' => true]);
        $this->travelClock('2027-01-04 10:00');
        TicketChanges::refund($one->tickets->first(), $this->refundData(40000, 1000, 4000), $this->me());
        TicketChanges::change($one->tickets->last(), $this->changeData(3000, 3500), $this->me());
        $void = $this->sell([['C C', 10000, 9000]], ['issued_on' => '2027-01-04']);
        Tickets::void($void->tickets->first(), 'গ্রাহক যাবেন না বললেন', false, $this->me());

        $months = TicketReport::profit($this->agency, '2026-12-01', '2027-01-31', 'month');
        $this->assertSame(['2027-01', '2026-12'], array_column($months['rows'], 'key'));
        // December: 3,000 - 1,000. January: 1,000 - 4,000 + 500.
        $this->assertSame([-250000, 200000], array_column($months['rows'], 'profit'));
        $books = -$this->balance('4956') - $this->balance('4959') - $this->balance('5990');
        $this->assertSame($books * 100, $months['sums']['profit']);
        $this->assertSame(2, $months['sums']['tickets']);

        $this->assertSame('Biman Bangladesh Airlines', TicketReport::profit($this->agency, '2026-12-01', '2027-01-31', 'airline')['rows'][0]['name']);
        $this->assertSame($this->agencyOwner->name, TicketReport::profit($this->agency, '2026-12-01', '2027-01-31', 'seller')['rows'][0]['name']);
    }

    public function test_ticks_beside_the_sheet_of_the_airline(): void
    {
        $sale = $this->sell([['A A', 50000, 47000, '111'], ['B B', 50000, 47000, '222']]);
        $ids = $sale->tickets->map(fn ($t) => (string) $t->id)->all();

        $this->assertSame(1, Tickets::match($this->agency, (string) $this->portal->id, [$ids[0]], $ids, $this->me()));
        $this->assertSame(['222'], TicketBook::ofSupplier($this->agency, (string) $this->portal->id, '2026-12-01', '2026-12-31', true)->pluck('ticket_number')->all());
        // Of another supplier: nothing.
        $this->assertSame(0, Tickets::match($this->agency, (string) $this->rahim->id, $ids, $ids, $this->me()));
        // A new fee has to be compared again.
        TicketChanges::change($sale->tickets->first(), $this->changeData(100, 100), $this->me());
        $this->assertNull($sale->tickets()->first()->matched_at);
        $this->assertSame(2, Voucher::query()->where('voucher_type', 'air_ticket')->count());
    }

    private function partyOf(Business $business): Party
    {
        $party = new Party(['name' => 'অন্য পোর্টাল']);
        $party->forceFill(['business_id' => $business->id])->save();

        return $party;
    }
}
