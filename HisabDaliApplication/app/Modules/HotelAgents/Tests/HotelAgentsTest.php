<?php

namespace App\Modules\HotelAgents\Tests;

use App\Models\Voucher;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Modules\HotelAgents\Models\HotelAgentStay;
use App\Modules\HotelAgents\Support\AgentBook;
use App\Modules\HotelAgents\Support\AgentMoney;
use App\Modules\HotelAgents\Support\Agents;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\HotelStays\Tests\HotelSetup;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M69.05 The commission follows the bill of the rooms, money the agent took is owed by it, and settling leaves what the ledger says. Added by hand (batch 41). */
class HotelAgentsTest extends TestCase
{
    use HotelSetup;
    use RefreshDatabase;

    private HotelAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHotel();
        $this->agent = $this->newAgent('Agent One', ['percent' => '12.5']);
    }

    /** @param array<string, mixed> $more */
    private function newAgent(string $name, array $more = []): HotelAgent
    {
        return Agents::save($this->hotel, null, $more + ['party_name' => $name, 'percent' => null, 'base' => 'rooms', 'taker' => 'hotel', 'state' => 'open'], $this->by);
    }

    /** Came on the 27th for two nights at 3,000, leaves today. @param array<string, mixed> $more */
    private function sent(array $more = []): HotelStay
    {
        $this->clock('2026-12-27 14:00');
        $stay = $this->inHouse($more + ['arrive_on' => '2026-12-27', 'leave_on' => '2026-12-29', 'agent_id' => (string) $this->agent->id, 'asked_by' => 'agent']);
        $this->clock('2026-12-29 11:00');

        return $stay;
    }

    /** @param array<string, mixed> $more */
    private function leave(HotelStay $stay, array $more = []): HotelStay
    {
        return StayMoney::checkOut($stay, $more + ['form_key' => (string) Str::uuid()], $this->by);
    }

    /** @return array{due: int, owed: int, net: int} what the agent owes and is owed, the same as the ledger says and as stays and rest add up to */
    private function sums(?HotelAgent $agent = null): array
    {
        $agent ??= $this->agent;
        $ledger = fn (string $code) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.business_id', $this->hotel->id)->where('a.code', $code)->where('l.party_id', $agent->party_id)->sum(DB::raw('l.debit - l.credit'));
        $of = AgentBook::account($this->hotel, $agent);
        $this->assertSame([$ledger('1100'), -$ledger('2010')], [$of['due'], $of['owed']]);
        $this->assertSame([$of['due'], $of['owed']], [array_sum(array_column($of['rows'], 'due_left')) + $of['rest_due'], array_sum(array_column($of['rows'], 'commission_left')) + $of['rest_owed']]);

        return ['due' => $of['due'], 'owed' => $of['owed'], 'net' => $of['net']];
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function settle(array $more = []): array
    {
        return AgentMoney::settle($this->hotel, $this->agent, $more + ['form_key' => (string) Str::uuid(), 'stays' => array_column(AgentBook::account($this->hotel, $this->agent)['rows'], 'id')], $this->by);
    }

    public function test_the_commission_is_written_once_with_the_bill_and_goes_with_it(): void
    {
        $stay = $this->sent();
        $this->assertSame(['due' => 0, 'owed' => 0, 'net' => 0], $this->sums());
        $out = $this->leave($stay, ['discount_type' => 'amount', 'discount_value' => '200']);
        // 6,000 less 200, 12.5 percent.
        $this->assertSame(['due' => 0, 'owed' => 72500, 'net' => -72500], $this->sums());
        $this->assertSame(72500, $this->balance('5954'));
        $paper = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->assertSame([(string) $stay->operation_id, 0, 72500], [(string) $paper->operation_id, (int) $paper->paid_paisa, (int) $paper->total_paisa]);

        // One night comes off the bill: the commission is lower.
        $sale = StayMoney::salesOf([(string) $out->id])->first();
        $line = SalesBook::lines($sale, 'item')->first();
        $return = SalesService::createReturn($this->hotel, $sale, ['voucher_date' => '2026-12-29', 'return_reason' => 'no hot water', 'lines' => [(string) $line->id => ['qty' => '1']], 'refunds' => []], $this->by);
        $this->assertSame(36250, $this->sums()['owed']);
        SalesService::reverseReturn($return, 'Written wrongly', $this->by);
        $this->assertSame(72500, $this->sums()['owed']);

        // The bill is taken back: nothing is owed. Leaving again writes it again.
        StayMoney::undoCheckOut($out, 'Still here', $this->by);
        $this->assertSame([0, 0], [$this->sums()['owed'], $this->balance('5954')]);
        $this->leave($out->fresh());
        $this->assertSame(75000, $this->sums()['owed']);
    }

    public function test_a_bill_of_rooms_in_parts_and_a_percent_of_all(): void
    {
        $this->agent = $this->newAgent('Agent Two', ['percent' => '10', 'base' => 'all']);
        $stay = $this->sent();
        StayMoney::charge($stay, ['form_key' => (string) Str::uuid(), 'services' => [['kind' => 'laundry', 'name' => 'Laundry', 'qty' => '1', 'rate' => '500']]], $this->by);
        $this->assertSame(0, $this->sums()['owed']);
        StayMoney::billNights($stay, '2026-12-28', $this->by);
        $this->assertSame(35000, $this->sums()['owed']);
        $this->leave($stay);
        $this->assertSame([65000, 2], [$this->sums()['owed'], Voucher::query()->where('voucher_type', 'expense')->where('status', 'posted')->count()]);
    }

    public function test_the_terms_are_those_of_the_day_it_was_booked(): void
    {
        $stay = $this->sent();
        Agents::save($this->hotel, $this->agent, ['percent' => '20', 'base' => 'all', 'taker' => 'agent', 'state' => 'open'], $this->by);
        $this->leave($stay);
        $this->assertSame(75000, $this->sums()['owed']);
        $this->assertSame([1250, 'rooms', 'hotel'], array_values(HotelAgentStay::query()->sole()->only(['permyriad', 'base', 'taker'])));
        // No percent agreed: nothing is written.
        $none = $this->newAgent('Agent None');
        $this->leave($this->sent(['agent_id' => (string) $none->id, 'rooms' => [$this->room('102')]]));
        $this->assertSame(0, $this->sums($none)['owed']);
    }

    public function test_another_sum_with_a_word_a_net_sum_and_one_called_off(): void
    {
        $stay = $this->leave($this->sent());
        $terms = ['percent' => '12.5', 'base' => 'rooms', 'taker' => 'hotel'];
        $this->refused('hotel_agents.word', fn () => Agents::agree($stay, $terms + ['commission' => '500'], $this->by));
        Agents::agree($stay, $terms + ['commission' => '500', 'word' => 'Agreed by phone'], $this->by);
        $this->assertSame(50000, $this->sums()['owed']);
        // The hotel gets 5,200 for the rooms; they were billed at 6,000.
        Agents::agree($stay, $terms + ['net' => '5200'], $this->by);
        $this->assertSame(80000, $this->sums()['owed']);
        Agents::agree($stay, $terms, $this->by);
        $this->assertSame(75000, $this->sums()['owed']);
        // Taken back on the common page: it is not written again behind his back.
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'expense')->where('status', 'posted')->sole(), 'Not this one', $this->by);
        $this->assertSame([0, 0], [$this->sums()['owed'], (int) HotelAgentStay::query()->sole()->typed_paisa]);

        $off = $this->stay(['arrive_on' => '2027-01-05', 'leave_on' => '2027-01-07', 'agent_id' => (string) $this->agent->id]);
        $off = StayMoney::callOff($off, ['form_key' => (string) Str::uuid(), 'reason' => 'Ill'], $this->by);
        $this->assertSame(0, $this->sums()['owed']);
        Agents::agree($off, $terms + ['commission' => '100', 'word' => 'Agreed fee'], $this->by);
        $this->assertSame(10000, $this->sums()['owed']);
    }

    public function test_the_guest_paid_the_agent_and_it_settles_several_stays_at_once(): void
    {
        $one = $this->leave($this->sent(), ['agent' => '6000']);
        $two = $this->leave($this->sent(['rooms' => [$this->room('102')]]), ['agent' => '4000', 'amount' => '2000']);
        $this->assertSame([0, 0, 0], [$this->owed(), StayMoney::figures($one)['due'], StayMoney::figures($two)['due']]);
        $this->assertSame(['due' => 1000000, 'owed' => 150000, 'net' => 850000], $this->sums());

        $cash = $this->balance('1010');
        $form = ['form_key' => (string) Str::uuid(), 'stays' => [(string) $one->id], 'got' => '5000'];
        $this->assertSame(['off' => 75000, 'got' => 500000, 'gave' => 0, 'left' => 25000], $this->settle($form));
        $this->assertSame(['off' => 75000, 'got' => 500000, 'gave' => 0, 'left' => 25000], $this->settle($form));
        $this->assertSame([['due' => 425000, 'owed' => 75000, 'net' => 350000], 500000], [$this->sums(), $this->balance('1010') - $cash]);
        $left = array_column(AgentBook::account($this->hotel, $this->agent)['rows'], 'due_left', 'id');
        $this->assertSame([25000, 400000], [$left[(string) $one->id], $left[(string) $two->id]]);

        $this->refused('hotel_agents.over_agent', fn () => $this->settle(['got' => '3501']));
        $this->assertSame(0, $this->settle(['got' => '3500'])['left']);
        $this->assertSame(['due' => 0, 'owed' => 0, 'net' => 0], $this->sums());
        $this->refused('hotel_agents.no_stays', fn () => $this->settle(['got' => '1']));

        // The money that came is taken back on a common page: it is owed again, stay by stay.
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'collection')->where('party_id', $this->agent->party_id)->where('total_paisa', 350000)->sole(), 'It did not come', $this->by);
        $this->assertSame(['due' => 350000, 'owed' => 0, 'net' => 350000], $this->sums());
    }

    public function test_the_hotel_pays_the_commission_and_a_statement_ends_where_the_books_do(): void
    {
        $this->leave($this->sent(), ['amount' => '6000']);
        $this->refused('hotel_agents.over_us', fn () => $this->settle(['gave' => '751']));
        $this->assertSame(['off' => 0, 'got' => 0, 'gave' => 70000, 'left' => -5000], $this->settle(['gave' => '700']));
        $this->assertSame(['due' => 0, 'owed' => 5000, 'net' => -5000], $this->sums());
        $this->leave($this->sent(['rooms' => [$this->room('102')]]), ['agent' => '6000']);
        $statement = AgentBook::statement($this->hotel, $this->agent, '2026-12-01', '2026-12-31');
        $this->assertSame([0, $this->sums()['net'], 4], [$statement['before'], $statement['after'], count($statement['rows'])]);
        $this->assertSame($this->sums()['net'], AgentBook::statement($this->hotel, $this->agent, '2027-01-01', '2027-01-31')['before']);
    }

    public function test_money_the_agent_took_later_and_an_agent_that_is_changed(): void
    {
        $stay = $this->sent();
        $key = (string) Str::uuid();
        AgentMoney::guestPaid($stay, 600000, $key, $this->by);
        AgentMoney::guestPaid($stay, 600000, $key, $this->by);
        $this->assertSame([600000, -600000], [$this->sums()['due'], $this->owed()]);
        $this->refused('hotel_agents.over_guest', fn () => AgentMoney::guestPaid($stay, 1, (string) Str::uuid(), $this->by));
        $other = $this->newAgent('Agent Two', ['percent' => '10']);
        $this->refused('hotel_agents.agent_money', fn () => Stays::change($stay->fresh(), ['agent_id' => (string) $other->id], $this->by));
        $this->leave($stay->fresh());
        $this->assertSame([0, 600000], [$this->owed(), $this->sums()['due']]);
        // Taken back: the guest owes it again.
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'hotel_agent_due')->sole(), 'He paid nobody', $this->by);
        $this->assertSame([600000, 0, 600000], [$this->owed(), $this->sums()['due'], StayMoney::figures($stay->fresh())['due']]);

        $free = $this->stay(['rooms' => [$this->room('201')], 'adults' => 1, 'agent_id' => (string) $this->agent->id]);
        Stays::change($free, ['agent_id' => (string) $other->id], $this->by);
        $this->assertSame((string) $other->id, (string) Agents::of($free)->agent_id);
        Stays::change($free->fresh(), ['agent_id' => null], $this->by);
        $this->assertNull(Agents::of($free));
        $this->refused('hotel_agents.in_use', fn () => Agents::remove($this->hotel, $this->agent));
        Agents::remove($this->hotel, $other);
        $this->assertSame(1, HotelAgent::query()->count());
    }

    public function test_an_agent_that_is_named_after_the_nights_were_billed_gets_its_commission(): void
    {
        $stay = $this->sent(['agent_id' => null]);
        StayMoney::billNights($stay, '2026-12-29', $this->by);
        // No other bill follows: all nights are billed already.
        Stays::change($stay->fresh(), ['agent_id' => (string) $this->agent->id], $this->by);
        $this->assertSame([75000, 75000], [$this->sums()['owed'], $this->balance('5954')]);
        $this->leave($stay->fresh());
        $this->assertSame(75000, $this->sums()['owed']);
    }

    public function test_settling_waits_for_the_business_before_the_person(): void
    {
        $this->leave($this->sent(), ['agent' => '6000']);
        DB::enableQueryLog();
        $this->settle(['got' => '100']);
        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => preg_match('/for (no key )?update/', $q) === 1 && preg_match('/from "(businesses|parties)"/', $q) === 1));
        // The other way round a check-out that writes a commission of this agent and this would wait for each other.
        $this->assertStringContainsString('from "businesses"', $locks[0]);
        $this->assertStringContainsString('from "parties"', array_values(array_filter($locks, fn (string $q) => ! str_contains($q, 'from "businesses"')))[0]);
        $this->assertNotSame([], array_filter($locks, fn (string $q) => str_contains($q, 'from "parties"')));
    }

    public function test_a_return_on_the_common_page_locks_the_stay_first(): void
    {
        $stay = $this->leave($this->sent());
        $sale = StayMoney::salesOf([(string) $stay->id])->first();
        $line = SalesBook::lines($sale, 'item')->first();
        DB::enableQueryLog();
        SalesService::createReturn($this->hotel, $sale, ['voucher_date' => '2026-12-29', 'return_reason' => 'no hot water', 'lines' => [(string) $line->id => ['qty' => '1']], 'refunds' => []], $this->by);
        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_contains($q, 'for update') || str_contains($q, 'pg_advisory_xact_lock')));
        // The desk locks the hotel, then the business: the other way round the two would wait for each other.
        $this->assertStringContainsString('pg_advisory_xact_lock', $locks[0]);
        $this->assertStringContainsString('from "hotel_stays"', $locks[1]);
        $this->assertSame(37500, $this->sums()['owed']);
    }
}
