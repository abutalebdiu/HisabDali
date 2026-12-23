<?php

namespace App\Modules\LaundryWork\Tests;

use App\Models\AuditLog;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryClaims\Support\Claims;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryOrders\Tests\LaundrySetup;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryWork\Models\LaundryMove;
use App\Modules\LaundryWork\Support\Work;
use App\Modules\LaundryWork\Support\WorkBoard;
use App\Modules\LaundryWork\Support\WorkException;
use App\Modules\LaundryWork\Support\WorkSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.03 The states of clothes and their order, step by step. Added by hand (batch 27). */
class WorkTest extends TestCase
{
    use LaundrySetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
    }

    /** "in in wash:2 done" of the pieces, in the order of their tags. */
    private function where(LaundryOrder $order): string
    {
        return $order->pieces()->get()->map(fn (LaundryPiece $p) => $p->state === 'working' ? $p->step : $p->state)->implode(' ');
    }

    private function state(LaundryOrder $order): string
    {
        $row = $order->fresh(['operation']);
        // The operation and the order always say the same.
        $this->assertSame($row->operation->status, $row->state);

        return $row->state;
    }

    /** @return list<LaundryPiece> */
    private function tags(LaundryOrder $order, int ...$no): array
    {
        return $order->pieces()->whereIn('no', $no)->get()->all();
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (WorkException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('laundry_work.errors', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** @return list<string> */
    private function ids(LaundryOrder $order, int ...$no): array
    {
        return array_map(fn (LaundryPiece $p) => (string) $p->getKey(), $this->tags($order, ...$no));
    }

    public function test_an_order_goes_through_the_steps_of_the_laundry(): void
    {
        $order = $this->laundryOrder();
        $steps = WorkSteps::of($this->laundry);
        $this->assertSame(['wash', 'iron', 'pack'], $steps);
        $press = function () use ($order, $steps) {
            $next = WorkSteps::next($order->pieces()->get(), $steps);
            Work::press($order, $next, $this->laundryUserId);

            return $next.': '.$this->where($order).' = '.$this->state($order);
        };

        $this->assertSame('wash: wash wash wash wash = active', $press());
        $this->assertSame('iron: iron iron iron iron = active', $press());
        $this->assertSame('pack: pack pack pack pack = active', $press());
        $this->assertNull($order->fresh()->ready_at);
        $this->laundryClock('2026-12-24 15:00');
        $this->assertSame('ready: done done done done = ready', $press());
        $this->assertSame('2026-12-24 09:00', $order->fresh()->ready_at->format('Y-m-d H:i'));
        $this->assertNull(WorkSteps::next($order->pieces()->get(), $steps));
        // Pressed twice: nothing more is written.
        $this->assertNull(Work::ready($order, $this->laundryUserId));
        $this->assertSame([4, 4, 4, 4], Work::history($order)->pluck('pieces')->all());
    }

    public function test_single_pieces_go_ahead_and_the_order_waits_for_the_last_one(): void
    {
        $order = $this->laundryOrder();
        Work::move($this->tags($order, 1, 2), 'iron', $this->laundryUserId);
        $this->assertSame('iron iron in in', $this->where($order));
        $this->assertSame('active', $this->state($order));
        // The press for the whole order takes those that are furthest back, and leaves the others where they are.
        $this->assertSame('wash', WorkSteps::next($order->pieces()->get(), WorkSteps::of($this->laundry)));
        Work::press($order, 'wash', $this->laundryUserId);
        $this->assertSame('iron iron wash wash', $this->where($order));
        Work::move($this->tags($order, 1, 2, 3), 'ready', $this->laundryUserId);
        $this->assertSame('active', $this->state($order));
        Work::move($this->tags($order, 4), 'ready', $this->laundryUserId);
        $this->assertSame('ready', $this->state($order));
        // One is washed again: the order is not ready any more.
        Work::move($this->tags($order, 4), 'wash', $this->laundryUserId);
        $this->assertSame(['active', null], [$this->state($order), $order->fresh()->ready_at]);
        // Pieces of two orders in one go; what is there already stays.
        $other = $this->laundryOrder();
        $moves = Work::move([...$this->tags($order, 4), ...$this->tags($other, 1)], 'wash', $this->laundryUserId);
        $this->assertSame([(string) $other->id], array_map(fn (LaundryMove $m) => (string) $m->order_id, $moves));
        $this->refused('step', fn () => Work::move($this->tags($order, 4), 'dry', $this->laundryUserId));
        $this->refused('step', fn () => Work::press($order, 'dry', $this->laundryUserId));
    }

    public function test_the_laundry_has_its_own_steps(): void
    {
        $order = $this->laundryOrder();
        Work::press($order, 'pack', $this->laundryUserId);
        LaundrySettings::save($this->laundry, ['work_steps' => ['marks', 'wash', 'dry', 'iron']]);
        // Packing is gone from the list: after it everything of the list is behind these pieces.
        $this->assertSame('ready', WorkSteps::next($order->pieces()->get(), WorkSteps::of($this->laundry->fresh())));
        Work::move($this->tags($order, 1), 'marks', $this->laundryUserId);
        $this->assertSame('wash', WorkSteps::next($order->pieces()->get(), WorkSteps::of($this->laundry->fresh())));
    }

    public function test_a_piece_that_cannot_be_found_does_not_hold_the_others(): void
    {
        $order = $this->laundryOrder();
        Work::press($order, 'iron', $this->laundryUserId);
        [$lost] = $this->tags($order, 2);
        Work::mark($lost, 'missing', ' কাউন্টারে নেই ', $this->laundryUserId);
        $this->refused('already', fn () => Work::mark($lost, 'missing', null, $this->laundryUserId));
        Work::ready($order, $this->laundryUserId);
        $this->assertSame('done missing done done', $this->where($order));
        $this->assertSame('ready', $this->state($order));
        $this->assertSame([$lost->tag], WorkBoard::marked($this->laundry)->pluck('tag')->all());

        Bills::create($order, [['account_id' => $this->laundryCash, 'amount' => '240']], $this->laundryUserId);
        $this->refused('missing_first', fn () => Work::give($order, $this->ids($order, 1, 2), [], $this->laundryUserId));
        Work::give($order, $this->ids($order, 1, 3, 4), ['person' => 'করিম'], $this->laundryUserId);
        $this->assertSame(['delivered', 'given missing given given'], [$this->state($order), $this->where($order)]);
        $this->assertNotNull($order->fresh()->delivered_at);

        // It turns up: back where it was, at the iron, and the order is open again.
        Work::found($lost, $this->laundryUserId);
        $this->assertSame(['active', 'given iron given given'], [$this->state($order), $this->where($order)]);
        $this->refused('not_marked', fn () => Work::found($lost, $this->laundryUserId));
        Work::ready($order, $this->laundryUserId);
        Work::give($order, $this->ids($order, 2), [], $this->laundryUserId);
        $this->assertSame('delivered', $this->state($order));
        $this->refused('given', fn () => Work::mark($lost, 'missing', null, $this->laundryUserId));
        $this->refused('given', fn () => Work::move([$lost], 'wash', $this->laundryUserId));
        // The log knows the tag and the order, not the name.
        $log = AuditLog::query()->where('event', 'like', 'service.laundry.order.%')->pluck('summary')->implode(' | ');
        $this->assertStringContainsString($lost->tag, $log);
        $this->assertStringNotContainsString('করিম', $log);
    }

    public function test_a_claim_and_the_board_say_the_same(): void
    {
        $order = $this->laundryOrder();
        Work::press($order, 'iron', $this->laundryUserId);
        [$lost] = $this->tags($order, 2);
        $claim = Claims::open($this->laundry, ['form_key' => (string) Str::uuid(), 'piece_id' => (string) $lost->id, 'kind' => 'missing', 'seen_on' => '2026-12-23'], $this->laundryUserId);
        $this->assertSame('iron missing iron iron', $this->where($order));
        Claims::found($claim, false, $this->laundryUserId);
        $this->assertSame('iron iron iron iron', $this->where($order));

        $again = Claims::open($this->laundry, ['form_key' => (string) Str::uuid(), 'piece_id' => (string) $lost->id, 'kind' => 'missing', 'seen_on' => '2026-12-23'], $this->laundryUserId);
        $this->assertCount(1, WorkBoard::marked($this->laundry));
        Claims::refuse($again, 'গ্রাহকের সাথে কথা হয়েছে', $this->laundryUserId);
        $this->assertCount(0, WorkBoard::marked($this->laundry));
    }

    public function test_a_spoilt_piece_can_still_be_given_back(): void
    {
        $order = $this->laundryOrder([$this->clothes($this->shirt, $this->washIron)]);
        [$shirt] = $this->tags($order, 1);
        Work::press($order, 'iron', $this->laundryUserId);
        Work::mark($shirt, 'damaged', 'হাতায় দাগ', $this->laundryUserId);
        // There is something to show the customer.
        $this->assertSame('ready', $this->state($order));
        $this->refused('damaged', fn () => Work::move([$shirt], 'wash', $this->laundryUserId));
        Bills::create($order, [], $this->laundryUserId);
        Work::give($order, $this->ids($order, 1), [], $this->laundryUserId);
        $this->assertSame('delivered', $this->state($order));

        $only = $this->laundryOrder([$this->clothes($this->shirt, $this->washIron)]);
        Work::mark($this->tags($only, 1)[0], 'missing', null, $this->laundryUserId);
        $this->assertSame('active', $this->state($only));
    }

    public function test_the_last_press_is_taken_back_one_after_the_other(): void
    {
        $order = $this->laundryOrder();
        Work::move($this->tags($order, 1), 'wash', $this->laundryUserId);
        Work::press($order, 'iron', $this->laundryUserId);
        Work::ready($order, $this->laundryUserId);
        Bills::create($order, [], $this->laundryUserId);
        $give = Work::give($order, $this->ids($order, 1, 2, 3, 4), [], $this->laundryUserId);

        $this->refused('changed', fn () => Work::undo($order, $this->laundryUserId, (string) Work::history($order)->last()->getKey()));
        $this->assertTrue(Work::undo($order, $this->laundryUserId, (string) $give->getKey())->is($give));
        $this->assertSame(['ready', 'done done done done'], [$this->state($order), $this->where($order)]);
        $this->assertNull($order->pieces()->whereNotNull('given_at')->first());
        Work::undo($order, $this->laundryUserId);
        $this->assertSame(['active', 'iron iron iron iron'], [$this->state($order), $this->where($order)]);
        Work::undo($order, $this->laundryUserId);
        $this->assertSame(['active', 'wash in in in'], [$this->state($order), $this->where($order)]);
        Work::undo($order, $this->laundryUserId);
        $this->assertSame(['planned', 'in in in in'], [$this->state($order), $this->where($order)]);
        $this->refused('nothing', fn () => Work::undo($order, $this->laundryUserId));
        // What was taken back stays in the history.
        $this->assertCount(4, Work::history($order)->whereNotNull('undone_at'));
    }

    public function test_handing_over_asks_for_the_bill_first_and_happens_once(): void
    {
        $order = $this->laundryOrder();
        Work::ready($order, $this->laundryUserId);
        $this->refused('not_billed', fn () => Work::give($order, $this->ids($order, 1), [], $this->laundryUserId));
        $this->refused('none', fn () => Work::give($order, [], [], $this->laundryUserId));
        // Somebody else's piece is none of this order.
        $other = $this->laundryOrder();
        $this->refused('none', fn () => Work::give($order, $this->ids($other, 1), [], $this->laundryUserId));

        Bills::create($order, [], $this->laundryUserId);
        $data = ['form_key' => (string) Str::uuid(), 'person' => 'করিম'];
        $first = Work::give($order, $this->ids($order, 1, 2), $data, $this->laundryUserId);
        $this->assertTrue(Work::give($order, $this->ids($order, 1, 2), $data, $this->laundryUserId)->is($first));
        $this->assertSame(['ready', 'given given done done'], [$this->state($order), $this->where($order)]);
        $this->refused('given', fn () => Work::give($order, $this->ids($order, 2, 3), [], $this->laundryUserId));
    }

    public function test_a_cancelled_order_stays_as_it_is(): void
    {
        $order = $this->laundryOrder();
        Work::press($order, 'wash', $this->laundryUserId);
        Orders::cancel($order, 'গ্রাহক ফেরত নিয়েছেন', $this->laundryUserId);

        foreach ([fn () => Work::press($order, 'iron', $this->laundryUserId), fn () => Work::undo($order, $this->laundryUserId), fn () => Work::mark($this->tags($order, 1)[0], 'missing', null, $this->laundryUserId), fn () => Work::give($order, $this->ids($order, 1), ['unbilled' => true], $this->laundryUserId)] as $do) {
            $this->refused('cancelled', $do);
        }

        $this->assertSame(0, collect(WorkBoard::groups($this->laundry))->sum('count'));
    }

    public function test_the_parts_of_the_board(): void
    {
        $due = fn (string $day, ?string $time = null, bool $express = false) => $this->laundryOrder(null, ['due_on' => $day, 'due_time' => $time, 'express' => $express]);
        $morning = $due('2026-12-23', '12:00');
        $today = $due('2026-12-23');
        $tomorrow = $due('2026-12-24', '10:00');
        $later = $due('2026-12-28');
        $done = $due('2026-12-23');
        Work::ready($done, $this->laundryUserId);
        $serials = fn () => array_map(fn (array $g) => $g['orders']->pluck('serial')->all(), WorkBoard::groups($this->laundry));
        $this->assertSame(['late' => [], 'today' => [$morning->serial, $today->serial], 'tomorrow' => [$tomorrow->serial], 'later' => [$later->serial], 'ready' => [$done->serial]], $serials());
        $this->laundryClock('2026-12-23 13:00');
        $this->assertSame([[$morning->serial], [$today->serial]], [$serials()['late'], $serials()['today']]);
        $this->laundryClock('2026-12-24 09:00');
        $this->assertSame([[$morning->serial, $today->serial], [$tomorrow->serial]], [$serials()['late'], $serials()['today']]);

        $this->assertSame(0, WorkBoard::uncollected($this->laundry)->count());
        $this->laundryClock('2026-12-30 11:01');
        $this->assertSame([$done->serial], WorkBoard::uncollected($this->laundry)->pluck('serial')->all());

        // The number of questions to the database does not grow with the orders.
        $count = function () {
            DB::enableQueryLog();
            DB::flushQueryLog();
            WorkBoard::groups($this->laundry);

            return count(DB::getQueryLog());
        };
        $due('2026-12-30');
        $few = $count();
        $due('2026-12-30');
        $due('2026-12-30');
        $this->assertSame($few, $count());
    }
}
