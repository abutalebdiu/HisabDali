<?php

namespace App\Modules\Rentals\Tests;

use App\Models\Voucher;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Support\Bookings;
use App\Modules\Rentals\Support\Charges;
use App\Modules\Rentals\Support\Profit;
use App\Modules\Rentals\Support\RentalBooks;
use App\Modules\Rentals\Support\RentalException;
use App\Modules\Rentals\Support\RentalMoney;
use App\Modules\Rentals\Support\Rentals;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M39.03 The books of a rental are right to the paisa in every way it can end, and in every reversal. Added by hand (batch 24). */
class RentalBooksTest extends TestCase
{
    use RefreshDatabase;
    use RentalTestSetup;

    private const WHY = 'ভুল লেখা হয়েছিল তাই';

    public function test_paid_in_full_with_charges_a_discount_and_the_whole_deposit_back(): void
    {
        $rental = $this->booking();
        $this->receive($rental, 2000);
        $this->takeDeposit($rental, 3000);
        $this->assertBooks([500000, -200000, -300000, 0, 0], 'an advance and a deposit are no income');
        $this->assertMoney(['rent' => 500000, 'bill' => 500000, 'billed' => false, 'paid' => 200000, 'owed' => -200000, 'due' => 300000, 'deposit' => 300000], $rental);

        $this->wentAndCame($rental);
        Charges::put($rental, 'handover', [['kind' => 'extra_km', 'quantity' => 20.5, 'rate_paisa' => 2001, 'amount_paisa' => 41021]], (string) $this->user->getKey());
        Charges::put($rental, 'hand', [['kind' => 'toll', 'label' => 'পদ্মা সেতু', 'amount_paisa' => 75000], ['kind' => 'discount', 'amount_paisa' => 16021]], (string) $this->user->getKey());
        $this->assertMoney(['charges' => 100000, 'bill' => 600000, 'due' => 400000], $rental);

        $bill = $this->bill($rental);
        $this->assertSame([616021, 16021, 600000, 3], [(int) $bill->subtotal_paisa, (int) $bill->discount_paisa, (int) $bill->total_paisa, $bill->lines->count()]);
        $this->assertBooks([500000, 400000, -300000, -616021, 16021], 'the bill');
        $this->assertSame([-616021, 16021], [$this->book('4951', $rental, (string) $this->car->getKey()), $this->book('4960', $rental, (string) $this->car->getKey())], 'income and discount stand on the vehicle and the rental');
        $this->assertSame(Rental::RETURNED, $this->stateOf($rental));

        $this->receive($rental, 4000);
        $this->assertSame(Rental::RETURNED, $this->stateOf($rental), 'the deposit is still here');
        RentalBooks::depositBack($rental, 0, 300000, $this->cash(), '2026-12-25', (string) Str::uuid(), null);
        $this->assertBooks([600000, 0, 0, -616021, 16021], 'only the bill is left as cash');
        $this->assertSame(Rental::COMPLETED, $this->stateOf($rental));
        $this->assertMoney(['bill' => 600000, 'paid' => 600000, 'owed' => 0, 'due' => 0, 'deposit' => 0], $rental);
        $this->assertSame(['income' => 600000, 'cost' => 0, 'left' => 600000], Profit::of($rental));
        $this->assertSame('2026-12-25', $rental->fresh()->operation->ends_on->toDateString());
    }

    public function test_partly_paid_and_what_is_owed_is_taken_from_the_deposit(): void
    {
        $rental = $this->booking();
        $this->receive($rental, 1000);
        $this->takeDeposit($rental, 6000);
        $this->wentAndCame($rental);
        $this->bill($rental);
        $this->receive($rental, 2500);
        $this->assertMoney(['owed' => 150000, 'deposit' => 600000], $rental);

        // Not more than is owed, not more than there is.
        $this->refused('take_more', fn () => RentalBooks::depositBack($rental, 150001, 0, '', '2026-12-25', (string) Str::uuid(), null));
        $this->refused('back_more', fn () => RentalBooks::depositBack($rental, 150000, 450001, $this->cash(), '2026-12-25', (string) Str::uuid(), null));
        // In two steps: what is owed first, the rest later.
        RentalBooks::depositBack($rental, 150000, 0, '', '2026-12-25', (string) Str::uuid(), null);
        $this->assertBooks([950000, 0, -450000, -500000, 0]);
        $this->assertSame(Rental::RETURNED, $this->stateOf($rental));
        RentalBooks::depositBack($rental, 0, 450000, $this->cash(), '2026-12-25', (string) Str::uuid(), null);
        $this->assertBooks([500000, 0, 0, -500000, 0]);
        $this->assertSame(Rental::COMPLETED, $this->stateOf($rental));
        $this->refused('state', fn () => RentalBooks::depositBack($rental, 0, 100, $this->cash(), '2026-12-25', (string) Str::uuid(), null));
    }

    public function test_the_deposit_settled_with_one_voucher(): void
    {
        $rental = $this->booking();
        $this->takeDeposit($rental, 6000);
        $this->wentAndCame($rental);
        $this->bill($rental);
        $voucher = RentalBooks::depositBack($rental, 500000, 100000, $this->cash(), '2026-12-25', (string) Str::uuid(), null);
        $this->assertSame([600000, 100000], [(int) $voucher->total_paisa, (int) $voucher->paid_paisa]);
        $this->assertBooks([500000, 0, 0, -500000, 0]);
        $this->assertSame(Rental::COMPLETED, $this->stateOf($rental));
    }

    public function test_too_much_paid_goes_back(): void
    {
        $rental = $this->booking();
        $this->receive($rental, 5000);
        $this->wentAndCame($rental);
        Charges::put($rental, 'hand', [['kind' => 'discount', 'amount_paisa' => 80050]], (string) $this->user->getKey());
        $this->refused('bill_first', fn () => RentalBooks::refund($rental, 80050, $this->cash(), '2026-12-25', (string) Str::uuid(), null));
        $this->bill($rental);
        $this->assertMoney(['owed' => -80050, 'due' => -80050], $rental);
        $this->assertSame(Rental::RETURNED, $this->stateOf($rental));
        $this->refused('refund_more', fn () => RentalBooks::refund($rental, 80051, $this->cash(), '2026-12-25', (string) Str::uuid(), null));
        RentalBooks::refund($rental, 80050, $this->cash(), '2026-12-25', (string) Str::uuid(), null);
        $this->assertBooks([419950, 0, 0, -500000, 80050]);
        $this->assertSame(Rental::COMPLETED, $this->stateOf($rental));
    }

    public function test_cancelled_and_everything_goes_back(): void
    {
        $rental = $this->booking();
        $this->receive($rental, 2000);
        $this->takeDeposit($rental, 3000);
        Bookings::cancel($rental, $this->cancelled(['now' => true]), (string) $this->user->getKey());
        $this->assertSame(Rental::CANCELLED, $this->stateOf($rental));
        $this->assertBooks([0, 0, 0, 0, 0]);
        $this->assertMoney(['bill' => 0, 'paid' => 0, 'owed' => 0, 'due' => 0, 'deposit' => 0], $rental);
        $this->assertNull($rental->fresh()->invoice_voucher_id);
        $this->booking(['mobile' => '+8801711000010', 'name' => 'আরেকজন']);
    }

    public function test_cancelled_and_a_part_of_the_advance_is_kept(): void
    {
        $rental = $this->booking();
        $this->receive($rental, 2000);
        $this->takeDeposit($rental, 3000);
        $this->refused('keep_more', fn () => Bookings::cancel($rental, $this->cancelled(['keep' => 200001]), null));
        $this->assertSame(Rental::PLANNED, $this->stateOf($rental), 'nothing half done');
        Bookings::cancel($rental, $this->cancelled(['keep' => 50001, 'now' => true]), (string) $this->user->getKey());
        $this->assertBooks([50001, 0, 0, -50001, 0]);
        $this->assertMoney(['bill' => 50001, 'paid' => 50001, 'due' => 0, 'deposit' => 0], $rental);
        $this->assertSame(50001, Profit::of($rental)['left']);
    }

    public function test_cancelled_now_and_paid_back_later(): void
    {
        $rental = $this->booking();
        $this->receive($rental, 2000);
        $this->takeDeposit($rental, 3000);
        Bookings::cancel($rental, $this->cancelled(['keep' => 50000]), null);
        $this->assertBooks([500000, -150000, -300000, -50000, 0]);
        $this->assertMoney(['owed' => -150000, 'due' => -150000, 'deposit' => 300000], $rental);
        $this->refused('state', fn () => $this->receive($rental, 1));
        RentalBooks::refund($rental, 150000, $this->cash(), '2026-12-24', (string) Str::uuid(), null);
        RentalBooks::depositBack($rental, 0, 300000, $this->cash(), '2026-12-24', (string) Str::uuid(), null);
        $this->assertBooks([50000, 0, 0, -50000, 0]);
    }

    public function test_reversed_from_the_last_step_to_the_first(): void
    {
        $rental = $this->booking();
        $advance = $this->receive($rental, 1000);
        $deposit = $this->takeDeposit($rental, 5000);
        $this->wentAndCame($rental);
        $bill = $this->bill($rental);
        $back = RentalBooks::depositBack($rental, 400000, 100000, $this->cash(), '2026-12-25', (string) Str::uuid(), null);
        $this->assertBooks([500000, 0, 0, -500000, 0]);
        $this->assertSame(Rental::COMPLETED, $this->stateOf($rental));

        // Not the bill before what was taken for it, not the deposit before it is back in hand; nothing changes.
        $this->stopped('taken_first', $bill);
        $this->stopped('back_first', $deposit);
        $this->assertBooks([500000, 0, 0, -500000, 0]);

        Vouchers::reverse($back, self::WHY);
        $this->assertBooks([600000, 400000, -500000, -500000, 0]);
        $this->assertSame(Rental::RETURNED, $this->stateOf($rental), 'open again');
        $this->assertNull($rental->fresh()->operation->ends_on);
        $this->refused('billed', fn () => Rentals::undoBack($rental, null));

        Vouchers::reverse($bill, self::WHY);
        $this->assertBooks([600000, -100000, -500000, 0, 0]);
        $this->assertFalse($rental->fresh()->isBilled());

        Vouchers::reverse($advance, self::WHY);
        Vouchers::reverse($deposit, self::WHY);
        $this->assertBooks([0, 0, 0, 0, 0]);
        $this->assertMoney(['paid' => 0, 'deposit' => 0, 'billed' => false], $rental);

        // And once more from the start: the second bill is a new one.
        Charges::put($rental, 'hand', [['kind' => 'other', 'amount_paisa' => 100]], null);
        $again = $this->bill($rental);
        $this->assertNotSame($bill->number, $again->number);
        $this->assertSame(500100, (int) $again->total_paisa);
        $this->receive($rental, 5001);
        $this->assertSame(Rental::COMPLETED, $this->stateOf($rental));
    }

    public function test_reversing_after_a_cancel_and_a_refund_keeps_the_order(): void
    {
        $rental = $this->booking();
        $advance = $this->receive($rental, 2000);
        Bookings::cancel($rental, $this->cancelled(['keep' => 50000, 'now' => true]), null);
        $refund = RentalBooks::live($rental)->where('voucher_type', 'rental_refund')->sole();
        $kept = RentalBooks::live($rental)->where('voucher_type', 'rental_invoice')->sole();

        $this->stopped('refund_first', $advance);
        Vouchers::reverse($refund, self::WHY);
        $this->assertMoney(['owed' => -150000], $rental);
        $this->stopped('kept_first', $advance);
        Vouchers::reverse($kept, self::WHY);
        $this->assertMoney(['bill' => 0, 'owed' => -200000, 'due' => -200000], $rental);
        $this->assertNull($rental->fresh()->invoice_voucher_id);
        RentalBooks::refund($rental, 200000, $this->cash(), '2026-12-24', (string) Str::uuid(), null);
        $this->assertBooks([0, 0, 0, 0, 0]);
        $this->assertSame(Rental::CANCELLED, $this->stateOf($rental));
    }

    public function test_reversed_on_the_general_page_of_vouchers(): void
    {
        $rental = $this->booking();
        $this->wentAndCame($rental);
        $bill = $this->bill($rental);
        $this->receive($rental, 5000);
        $this->assertSame(Rental::COMPLETED, $this->stateOf($rental));
        $this->get(route('panel.vouchers.show', $bill))->assertOk()->assertSee(__('vouchers.types.rental_invoice'));
        $this->post(route('panel.vouchers.reverse', $bill), ['reason' => self::WHY])->assertSessionHasNoErrors();
        $this->assertSame(Rental::RETURNED, $this->stateOf($rental));
        $this->assertFalse($rental->fresh()->isBilled());
        $this->assertBooks([500000, -500000, 0, 0, 0]);
    }

    public function test_a_form_sent_twice_writes_once_and_a_rental_is_billed_once(): void
    {
        $rental = $this->booking();
        $key = (string) Str::uuid();
        $first = RentalBooks::receive($rental, 100000, $this->cash(), '2026-12-24', $key, null);
        $second = RentalBooks::receive($rental, 100000, $this->cash(), '2026-12-24', $key, null);
        $this->assertSame([$first->id, false], [$second->id, $second->wasRecentlyCreated]);
        // The same key for another kind of step is an old page.
        $this->refused('form', fn () => RentalBooks::takeDeposit($rental, 100000, $this->cash(), '2026-12-24', $key, null));
        $this->assertBooks([100000, -100000, 0, 0, 0]);

        $this->refused('state', fn () => $this->bill($rental));
        $this->wentAndCame($rental);
        $this->refused('bill_before', fn () => RentalBooks::bill($rental, '2026-12-24', (string) Str::uuid(), null));
        $key = (string) Str::uuid();
        $bill = RentalBooks::bill($rental, '2026-12-25', $key, null);
        $this->assertSame($bill->id, RentalBooks::bill($rental, '2026-12-25', $key, null)->id);
        $this->refused('billed', fn () => $this->bill($rental));
        $this->assertSame(1, Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'rental_invoice')->count());
        $this->refused('charge_state', fn () => Charges::put($rental, 'hand', [['kind' => 'toll', 'amount_paisa' => 100]], null));
        $this->refused('receive_more', fn () => $this->receive($rental, 4001));
    }

    public function test_a_bill_let_off_whole_and_a_discount_above_the_bill(): void
    {
        $rental = $this->booking();
        $this->wentAndCame($rental);
        $this->refused('discount_whole', fn () => Charges::put($rental, 'hand', [['kind' => 'discount', 'amount_paisa' => 500001]], null));
        Charges::put($rental, 'hand', [['kind' => 'discount', 'amount_paisa' => 500000]], null);
        $this->bill($rental);
        $this->assertBooks([0, 0, 0, -500000, 500000]);
        $this->assertSame(Rental::COMPLETED, $this->stateOf($rental));
    }

    public function test_two_rentals_of_one_customer_do_not_mix(): void
    {
        $one = $this->booking();
        $two = $this->booking(['asset_id' => (string) $this->vehicle('ঢাকা মেট্রো গ ৯৯-৯৯৯৯')->getKey(), 'rate_paisa' => 300000]);
        $this->assertSame((string) $one->party_id, (string) $two->party_id);
        $this->receive($two, 3000);
        $this->takeDeposit($one, 500);
        $both = RentalMoney::ofMany([$one, $two]);
        $this->assertSame([0, 500000, 50000], [$both[$one->getKey()]['paid'], $both[$one->getKey()]['due'], $both[$one->getKey()]['deposit']]);
        $this->assertSame([300000, 0, 0], [$both[$two->getKey()]['paid'], $both[$two->getKey()]['due'], $both[$two->getKey()]['deposit']]);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function cancelled(array $more): array
    {
        return $more + ['reason' => 'ক্রেতা আর যাবেন না', 'keep' => 0, 'now' => false, 'account_id' => $this->cash(), 'day' => '2026-12-24', 'key' => (string) Str::uuid()];
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (RentalException $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    private function stopped(string $reason, Voucher $voucher): void
    {
        try {
            Vouchers::reverse($voucher, self::WHY);
        } catch (VoucherException $e) {
            $this->assertSame('rental_'.$reason, $e->codeKey);

            return;
        }

        $this->fail('Not stopped: '.$reason);
    }
}
