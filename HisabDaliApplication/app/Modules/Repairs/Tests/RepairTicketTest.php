<?php

namespace App\Modules\Repairs\Tests;

use App\Models\Operation;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\Repairs\Support\DayNews;
use App\Modules\Repairs\Support\Parts;
use App\Modules\Repairs\Support\RepairSettings;
use App\Modules\Repairs\Support\Steps;
use App\Modules\Repairs\Support\Tickets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M63.03 A ticket and its steps: the number, the yes of the customer, parts, one step back, "could not be done", a thing that comes back, the morning notice and what goes after months. Added by hand (batch 38). */
class RepairTicketTest extends TestCase
{
    use RefreshDatabase;
    use RepairSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRepairs();
    }

    public function test_a_ticket_gets_its_number_and_a_form_counts_once(): void
    {
        $key = (string) Str::uuid();
        $ticket = $this->ticket(['form_key' => $key, 'imei' => '৩৫ ৬৯৩৮-০৩ ৫৬৪৩৮০৯']);
        $this->assertSame($ticket->getKey(), $this->ticket(['form_key' => $key])->getKey());
        $this->assertSame([1, 'planned', 'taken', '356938035643809', true, null], [$ticket->serial, $ticket->state, $ticket->step, $ticket->imei, $ticket->needs_yes, $ticket->price_paisa]);
        $this->assertStringStartsWith('MR-', $ticket->code());
        $this->assertSame(Operation::REPAIR_TICKET, $ticket->operation->operation_type);
        $this->assertSame(2, $this->ticket()->serial);
        $this->refused('fault', fn () => $this->ticket(['fault' => ' ']));
        $this->refused('model', fn () => $this->ticket(['model' => '']));
        $this->refused('imei', fn () => $this->ticket(['imei' => '12']));
        $this->refused('due_past', fn () => $this->ticket(['due_on' => '2026-12-25']));
        $this->assertSame([2, 0], [RepairTicket::query()->withoutGlobalScope('business')->count(), $this->income()]);
    }

    public function test_without_a_yes_no_repair_and_no_parts_when_no_price_was_told(): void
    {
        $ticket = $this->steps($this->ticket(), 1);
        $this->assertSame(['looked', 'active'], [$ticket->step, $ticket->state]);
        $this->refused('yes_first', fn () => Steps::step($ticket, 'looked', $this->by));
        $this->refused('yes_first', fn () => Parts::add($ticket, ['item_id' => (string) $this->display->getKey(), 'qty' => '1'], $this->by));
        $this->refused('no_price', fn () => Steps::agree($ticket, null, 'phone', $this->by));
        Steps::tell($ticket, 250000, $this->by);
        $this->assertSame('told', $ticket->step);
        $this->refused('yes_first', fn () => Steps::step($ticket, 'told', $this->by));
        $this->refused('yes_day', fn () => Steps::agree($ticket, '2026-12-27', 'phone', $this->by));
        $this->refused('how', fn () => Steps::agree($ticket, null, 'mail', $this->by));
        Steps::agree($ticket, null, 'phone', $this->by);
        $this->assertSame(['agreed', '2026-12-26', 'phone'], [$ticket->step, $ticket->agreed_on->toDateString(), $ticket->agreed_how]);
        Steps::step($ticket, 'agreed', $this->by);
        // A higher price asks again and the work waits; a lower one does not.
        Steps::tell($ticket, 200000, $this->by);
        $this->assertSame(['fixing', 200000], [$ticket->step, $ticket->price_paisa]);
        Steps::tell($ticket, 300000, $this->by);
        $this->assertSame(['told', null], [$ticket->step, $ticket->agreed_on]);

        // Told at the counter: nothing to ask. Switched off: nothing to ask either.
        $this->assertSame('ready', $this->readyTicket()->state);
        RepairSettings::save($this->shop, ['ask_yes' => 0]);
        $this->assertSame('fixing', $this->steps($this->ticket(), 2)->step);
    }

    public function test_one_step_back_and_twice_pressed(): void
    {
        $ticket = $this->ticket(['price_paisa' => 100000]);
        Steps::step($ticket, 'taken', $this->by);
        $this->refused('moved', fn () => Steps::step($ticket, 'taken', $this->by));
        $this->steps($ticket, 1);
        Steps::waitForParts($ticket, $this->by);
        $this->assertSame('parts', $ticket->step);
        $this->steps($ticket, 2);
        $this->assertSame(['ready', 'fixed', true], [$ticket->state, $ticket->outcome, $ticket->ready_at !== null]);
        Steps::back($ticket);
        $this->assertSame(['fixing', 'active', null, null], [$ticket->step, $ticket->refresh()->state, $ticket->outcome, $ticket->ready_at]);

        foreach (['parts', 'fixing', 'looked', 'taken'] as $step) {
            Steps::back($ticket);
            $this->assertSame($step, $ticket->step);
        }

        $this->refused('nothing_back', fn () => Steps::back($ticket));
        $this->assertSame(['planned', 'planned'], [$ticket->refresh()->state, $ticket->operation->refresh()->status]);
        $this->assertSame(5, $ticket->moves()->whereNotNull('undone_at')->count());
        $this->refused('fail_reason', fn () => Steps::fail($ticket, ' ', $this->by));
        Steps::fail($ticket, 'মাদারবোর্ড নষ্ট', $this->by);
        $this->assertSame(['ready', 'failed'], [$ticket->refresh()->state, $ticket->outcome]);
        Steps::back($ticket);
        $this->assertSame([null, null, 'taken'], [$ticket->outcome, $ticket->fail_reason, $ticket->step]);
    }

    public function test_parts_of_the_shop_are_held_and_nobody_puts_on_more_than_is_left(): void
    {
        $id = (string) $this->display->getKey();
        $one = $this->ticket(['price_paisa' => 300000]);
        $part = Parts::add($one, ['item_id' => $id, 'qty' => '8'], $this->by);
        $this->assertSame([$id => 8000], Parts::held($this->shop));
        $two = $this->ticket(['price_paisa' => 300000]);
        $this->refused('part_left', fn () => Parts::add($two, ['item_id' => $id, 'qty' => '3'], $this->by));
        Parts::add($two, ['item_id' => $id, 'qty' => '2'], $this->by);
        $this->assertSame('1, 2', Parts::heldList($this->shop)->sole()->tickets);
        $this->clean($this->get('/panel/stock/items/'.$id))->assertSee('১০ পিস');
        // Not repaired: its parts are free.
        Steps::fail($one, 'গ্রাহক চাননি', $this->by);
        $this->assertSame([$id => 2000], Parts::held($this->shop));
        Parts::drop($two->parts()->sole());
        $this->assertSame([], Parts::held($this->shop));
        $this->refused('part', fn () => Parts::add($two, ['qty' => '1'], $this->by));
        $this->refused('part_qty', fn () => Parts::add($two, ['name' => 'আঠা', 'qty' => '0'], $this->by));
        $this->assertSame('আঠা', Parts::add($two, ['name' => 'আঠা', 'qty' => '1'], $this->by)->name);
        $this->assertNotNull($part);
    }

    public function test_it_comes_back_within_the_days_of_the_repair_and_costs_nothing(): void
    {
        $first = $this->readyTicket(['warranty_days' => 30]);
        $this->give($first, ['work_paisa' => 200000, 'amount' => '2000']);
        $this->assertSame('2027-01-25', $first->refresh()->warranty_until->toDateString());
        $this->clock('2027-01-25 10:00');
        $again = $this->ticket(['parent_id' => (string) $first->getKey()]);
        $this->assertSame([true, 0, false, (string) $first->getKey(), (string) $this->rahim->getKey()], [$again->free, $again->price_paisa, $again->needs_yes, $again->parent_id, $again->party_id]);
        // A display out of the stock for nothing: it leaves the stock, nobody owes anything.
        $this->steps($again, 2);
        Parts::add($again, ['item_id' => (string) $this->display->getKey(), 'qty' => '1'], $this->by);
        $this->steps($again, 1);
        $before = $this->income();
        $this->give($again);
        $this->assertSame([0, 0, 0], $this->sums($again));
        $this->assertSame([$before, 9000, 80000], [$this->income(), \App\Modules\Stock\Support\StockService::onHand((string) $this->display->getKey()), $this->balance('5010')]);

        $this->clock('2027-01-26 10:00');
        $late = $this->ticket(['parent_id' => (string) $first->getKey()]);
        $this->assertSame([false, true], [$late->free, $late->needs_yes]);
        $this->refused('parent', fn () => $this->ticket(['parent_id' => (string) $late->getKey()]));
    }

    public function test_the_morning_notice_counts_and_names_nobody(): void
    {
        $this->ticket(['due_on' => '2026-12-26']);
        $this->ticket(['due_on' => '2026-12-26'])->forceFill(['taken_on' => '2026-12-20', 'due_on' => '2026-12-24'])->save();
        $this->readyTicket()->forceFill(['ready_at' => now()->subDays(7)])->save();
        $this->readyTicket()->forceFill(['ready_at' => now()->subDays(6)])->save();
        $this->assertSame(1, Tickets::waiting($this->shop)->count());
        $all = fn () => Notification::query()->where('type', 'repair.day')->where('channel', Notification::IN_APP)->get();
        $this->clock('2026-12-26 07:30');
        $this->assertSame(0, DayNews::run());
        $this->clock('2026-12-26 08:11');
        $this->assertSame(1, DayNews::run());
        DayNews::run();
        $this->assertCount(1, $all());
        $words = json_encode($all()->first()->getAttributes(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('আজ দিতে হবে ১ টা', $words.json_encode($all()->first()->toArray(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('রহিম', $words);
    }

    public function test_the_whole_imei_goes_some_months_after_the_ticket_is_closed(): void
    {
        $given = $this->readyTicket(['imei' => '356938035643809']);
        $this->give($given);
        $open = $this->ticket(['imei' => '356938035643817']);
        $this->clock('2028-12-25 10:00');
        $this->assertSame(0, Tickets::trim());
        $this->clock('2028-12-27 10:00');
        $this->assertSame([1, 0], [Tickets::trim(), Tickets::trim()]);
        $this->assertSame(['3809', '356938035643817'], [$given->refresh()->imei, $open->refresh()->imei]);
        // Nothing of the thing or its number is in the change log.
        $log = json_encode(DB::table('audit_logs')->where('business_id', $this->shop->getKey())->get(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('356938', $log);
        $this->assertStringNotContainsString('1711556688', $log);

        // The owner deletes the account.
        DB::table('businesses')->where('id', $this->shop->getKey())->update(['status' => 'closed']);
        Tickets::forget($this->by);
        $this->assertSame([null, null, ''], [$open->refresh()->imei, $open->fault, $open->model]);
    }
}
