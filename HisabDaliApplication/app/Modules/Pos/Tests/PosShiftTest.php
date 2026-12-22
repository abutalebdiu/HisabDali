<?php

namespace App\Modules\Pos\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\Cashbook\Models\CashCount;
use App\Modules\Cashbook\Support\CashCounts;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Models\PosShift;
use App\Modules\Pos\Support\PosException;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosShifts;
use Illuminate\Support\Str;

/**
 * M14.05 Shifts / daily closing: expected cash from the books against the
 * cash counted (the acceptance test), the reason of a difference, its
 * posting through a cash count, the hand-over, the next opening, reopening,
 * the rules for one open shift, and the closing pages. Written by hand
 * (batch 10); not run in the build box (no vendor/).
 */
class PosShiftTest extends PosTestCase
{
    private function opened(int $cashPaisa = 100000): PosShift
    {
        return PosShifts::open($this->business, $this->outlet, $cashPaisa, 'পরীক্ষা', $this->ownerId);
    }

    private function book(): int
    {
        return CashCounts::book(Account::query()->findOrFail($this->cash));
    }

    public function test_expected_and_counted_cash_are_compared_and_recorded(): void
    {
        $shift = $this->opened();
        $this->post(route('panel.pos.store', $this->outlet), $this->bill())->assertRedirect();
        $this->assertSame((string) $shift->id, $this->sales()->firstOrFail()->meta['pos']['shift_id']);

        $this->get(route('panel.pos_shifts.close', $shift))->assertOk();

        // Opening ৳1,000 + bill ৳220 = ৳1,220 expected; ৳1,170 counted: ৳50 short.
        $this->post(route('panel.pos_shifts.close_store', $shift), [
            'expected_seen_paisa' => '122000', 'counted_cash' => '১১৭০', 'reason' => 'চা-নাস্তার খরচ লেখা হয়নি',
        ])->assertRedirect(route('panel.pos_shifts.show', $shift))->assertSessionHasNoErrors();

        $shift->refresh();
        $this->assertSame(PosShift::CLOSED, $shift->status);
        $this->assertSame(122000, $shift->expected_paisa);
        $this->assertSame(117000, $shift->counted_paisa);
        $this->assertSame(-5000, $shift->difference_paisa);
        $this->assertSame(1, $shift->summary['bills']['count']);
        $this->assertSame(22000, $shift->summary['cash']['bills']);
        $this->assertSame(0, $shift->summary['cash']['other']);

        // The difference is in the books through a cash count (Dr 5920 / Cr cash).
        $count = CashCount::query()->findOrFail($shift->cash_count_id);
        $this->assertSame(CashCount::POSTED, $count->status);
        $this->assertSame(-5000, $count->difference_paisa);
        $this->assertSame(17000, $this->book());

        $this->get(route('panel.pos_shifts.show', $shift))->assertOk()->assertSee($shift->number);
        $this->get(route('panel.pos_shifts.sheet', $shift))->assertOk()->assertSee($shift->number);
        $this->get(route('panel.pos_shifts.index'))->assertOk()->assertSee($shift->number);
        $this->assertDatabaseHas('audit_logs', ['event' => 'commerce.pos.shift.closed']);
    }

    public function test_a_difference_above_the_tolerance_needs_a_reason_and_notes_add_up(): void
    {
        $shift = $this->opened(100000);

        $this->from(route('panel.pos_shifts.close', $shift))
            ->post(route('panel.pos_shifts.close_store', $shift), ['expected_seen_paisa' => '100000', 'counted_cash' => '900'])
            ->assertSessionHasErrors('reason');
        $this->post(route('panel.pos_shifts.close_store', $shift), ['expected_seen_paisa' => '100000', 'counted_cash' => '900', 'notes' => ['500' => '2']])
            ->assertSessionHasErrors('counted_cash');
        $this->assertTrue($shift->refresh()->isOpen());

        // ৳5 over is within the ৳10 tolerance: no reason asked, still posted.
        $this->post(route('panel.pos_shifts.close_store', $shift), ['expected_seen_paisa' => '100000', 'notes' => ['500' => '২', '5' => '1']])->assertSessionHasNoErrors();
        $this->assertSame(500, $shift->refresh()->difference_paisa);
        $this->assertNotNull($shift->cash_count_id);
        $this->assertSame([['note' => 500, 'count' => 2], ['note' => 5, 'count' => 1]], $shift->breakdown);
    }

    public function test_a_bill_made_while_counting_stops_the_closing(): void
    {
        $shift = $this->opened();
        $this->post(route('panel.pos.store', $this->outlet), $this->bill())->assertRedirect();

        $this->post(route('panel.pos_shifts.close_store', $shift), ['expected_seen_paisa' => '100000', 'counted_cash' => '1000'])
            ->assertSessionHasErrors('counted_cash');
        $this->assertTrue($shift->refresh()->isOpen());
    }

    public function test_hand_over_is_a_transfer_and_the_rest_opens_the_next_shift(): void
    {
        $shift = $this->opened();
        $this->post(route('panel.pos.store', $this->outlet), $this->bill())->assertRedirect();
        $bank = Account::query()->where('is_payment_account', true)->where('id', '!=', $this->cash)->where('status', Account::ACTIVE)->firstOrFail();

        PosShifts::close($this->business, $shift, ['counted_paisa' => 122000, 'expected_seen_paisa' => 122000, 'handover_account_id' => (string) $bank->id, 'handover_paisa' => 20000], $this->ownerId);

        $shift->refresh();
        $this->assertSame(102000, $shift->left_paisa);
        $this->assertSame('account_transfer', $shift->handoverVoucher->voucher_type);
        $this->assertSame(20000, CashCounts::book($bank));
        $this->assertNull($shift->cash_count_id);

        $this->get(route('panel.pos_shifts.create', ['outlet' => $this->outlet->id]))->assertOk()->assertViewHas('suggested', 102000);

        // Another opening amount needs a note.
        $this->post(route('panel.pos_shifts.store'), ['pos_outlet_id' => $this->outlet->id, 'opening_cash' => '500'])->assertSessionHasErrors('opening_note');
        $this->post(route('panel.pos_shifts.store'), ['pos_outlet_id' => $this->outlet->id, 'opening_cash' => '1020'])->assertSessionHasNoErrors();
        $this->assertSame(1, PosShift::query()->open()->count());
    }

    public function test_reopening_reverses_the_difference_and_only_the_last_shift_reopens(): void
    {
        // The opening ৳1,000 is in the cash book too, so the shortage can be posted there.
        Posting::post($this->business, now('Asia/Dhaka')->toDateString(), ['1010' => ['debit' => 100000], '3010' => ['credit' => 100000]],
            ['type' => 'test', 'id' => (string) Str::uuid()]);
        $first = $this->opened();
        PosShifts::close($this->business, $first, ['counted_paisa' => 90000, 'expected_seen_paisa' => 100000, 'reason' => 'ভুল করে কম গোনা হয়েছে'], $this->ownerId);
        $countId = $first->refresh()->cash_count_id;

        $this->post(route('panel.pos_shifts.reopen', $first), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('panel.pos_shifts.reopen', $first), ['reason' => 'আবার গুনে মেলাতে হবে'])->assertSessionHasNoErrors();

        $this->assertTrue($first->refresh()->isOpen());
        $this->assertSame(CashCount::REVERSED, CashCount::query()->findOrFail($countId)->status);
        $this->assertSame(100000, PosShifts::expected($first, $this->book()));

        PosShifts::close($this->business, $first, ['counted_paisa' => 100000, 'expected_seen_paisa' => 100000], $this->ownerId);
        $this->travel(1)->minutes();
        $second = PosShifts::open($this->business, $this->outlet, 100000, null, $this->ownerId);
        PosShifts::close($this->business, $second, ['counted_paisa' => 100000, 'expected_seen_paisa' => 100000], $this->ownerId);

        $this->expectException(PosException::class);
        PosShifts::reopen($this->business, $first->refresh(), 'আবার গুনে মেলাতে হবে', $this->ownerId);
    }

    public function test_one_open_shift_per_outlet_and_per_cash_account(): void
    {
        $this->opened();

        try {
            $this->opened();
            $this->fail('A second shift opened at the same outlet.');
        } catch (PosException $e) {
            $this->assertSame('already_open', $e->key());
        }

        $other = PosOutlets::save($this->business, null, [
            'name' => 'হাটের শাখা', 'stock_location_id' => $this->outlet->stock_location_id, 'payment_account_id' => $this->cash,
            'price_kind' => 'retail', 'receipt_paper' => 'a5', 'status' => Outlet::ACTIVE,
        ], $this->ownerId);

        try {
            PosShifts::open($this->business, $other, 0, null, $this->ownerId);
            $this->fail('Two shifts on one cash account.');
        } catch (PosException $e) {
            $this->assertSame('account_in_use', $e->key());
        }
    }

    public function test_the_owner_may_ask_for_an_open_shift_before_a_bill(): void
    {
        $this->put(route('panel.pos.settings_update'), ['shift_required' => '1', 'shift_tolerance' => '৫০', 'auto_print' => '1', 'offline_enabled' => '1'])->assertSessionHasNoErrors();
        $this->business->refresh();
        $this->assertTrue(PosShifts::required($this->business));
        $this->assertSame(5000, PosShifts::tolerance($this->business));

        $this->freshAccess();
        $this->postJson(route('panel.pos.store', $this->outlet), $this->bill())->assertStatus(422)->assertJsonValidationErrorFor('items');
        $this->assertSame(0, $this->sales()->count());

        $this->opened();
        $this->postJson(route('panel.pos.store', $this->outlet), $this->bill())->assertOk()->assertJsonStructure(['url', 'number', 'message']);
    }

    public function test_permissions(): void
    {
        $shift = $this->opened(0);
        PosShifts::close($this->business, $shift, ['counted_paisa' => 0, 'expected_seen_paisa' => 0], $this->ownerId);

        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.pos_shifts.show', $shift))->assertOk();
        $this->post(route('panel.pos_shifts.reopen', $shift), ['reason' => 'আবার গুনে মেলাতে হবে'])->assertStatus(403);

        // At an outlet with a staff list, someone not on it does not see its shifts.
        $listed = $this->signInStaff($this->business, 'data_entry');
        PosOutlets::setStaff($this->business, $this->outlet, [(string) $listed->id], $this->ownerId);
        $this->get(route('panel.pos_shifts.show', $shift))->assertOk();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.pos_shifts.show', $shift))->assertNotFound();
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'cash_count')->count());
    }
}
