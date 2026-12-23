<?php

namespace App\Modules\TravelBookings\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Support\BookingException;
use App\Modules\TravelBookings\Support\Bookings;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\Travellers\Tests\TravelSetup;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M44.03 The travel agency of Travellers\Tests\TravelSetup with bookings. Added by hand (batch 27). */
trait BookingSetup
{
    use TravelSetup;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpTravel();
    }

    /** Two adults at ৳1,45,000 of রহিম, all to pay today, unless told otherwise. @param array<string, mixed> $more as Bookings::make */
    protected function book(array $more = []): TravelBooking
    {
        return Bookings::make($this->agency, $more + ['group_id' => (string) $this->group->getKey(), 'party_id' => (string) $this->rahim->getKey(), 'counts' => [(string) $this->adult->getKey() => 2], 'plan' => ['kind' => 'once'], 'key' => (string) Str::uuid()], (string) $this->agencyOwner->getKey());
    }

    protected function pay(TravelBooking $booking, int $taka, ?string $day = null): Voucher
    {
        return Payments::receive($booking, $taka * 100, $this->cash(), $day ?? now('Asia/Dhaka')->toDateString(), (string) Str::uuid(), (string) $this->agencyOwner->getKey());
    }

    protected function giveBack(TravelBooking $booking, int $back, int $keep = 0, ?string $reason = null): Voucher
    {
        return Payments::giveBack($booking, $back * 100, $keep * 100, $this->cash(), now('Asia/Dhaka')->toDateString(), (string) Str::uuid(), (string) $this->agencyOwner->getKey(), $reason);
    }

    protected function cash(): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->agency->getKey())->where('code', '1010')->value('id');
    }

    /** Debit less credit of an account in taka, of everything or of one operation. */
    protected function ledger(string $code, ?string $operationId = null): float
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->agency->getKey())->where('a.code', $code)->when($operationId, fn ($q) => $q->where('l.operation_id', $operationId))
            ->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n') / 100;
    }

    /** Cash, 2160, 1100, 4955 and 4959 at once, in taka. @param array{0: int, 1: int, 2: int, 3: int, 4: int} $taka */
    protected function assertBooks(array $taka, string $when = ''): void
    {
        $this->assertEquals($taka, array_map(fn (string $c) => $this->ledger($c), ['1010', '2160', '1100', '4955', '4959']), $when);
        $all = DB::table('ledger_lines')->where('business_id', $this->agency->getKey())->selectRaw('coalesce(sum(debit), 0) as d, coalesce(sum(credit), 0) as c')->first();
        $this->assertSame((int) $all->d, (int) $all->c);
    }

    /** @param array<string, mixed> $some */
    protected function assertMoney(array $some, TravelBooking $booking): void
    {
        $money = Payments::of($booking->fresh());
        $this->assertSame($some, array_intersect_key(array_replace($some, $money), $some));
    }

    /** @param \Closure(): mixed $do */
    protected function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (BookingException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('travel_bookings.', $e->userMessage());

            return;
        } catch (VoucherException $e) {
            $this->assertStringContainsString($reason, $e->codeKey);

            return;
        }

        $this->fail('not refused: '.$reason);
    }

    /** What a form of the page of a booking sends. @param array<string, mixed> $boxes @return array<string, mixed> */
    protected function form(string $form, array $boxes): array
    {
        return collect($boxes + ['account' => $this->cash(), 'day' => now('Asia/Dhaka')->toDateString(), 'key' => (string) Str::uuid()])->mapWithKeys(fn ($v, string $k) => [$form.'_'.$k => $v])->all();
    }
}
