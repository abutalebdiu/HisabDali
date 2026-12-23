<?php

namespace App\Modules\SalonCommission\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SalonCommission\Models\CommissionPayment;
use App\Modules\SalonCommission\Models\CommissionSheet;
use App\Modules\SalonCommission\Support\Months;
use App\Modules\SalonCommission\Support\Payments;
use App\Modules\SalonCommission\Support\Reckon;
use App\Modules\SalonCommission\Support\Rules;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M42.04 Which rule counts, the sums of a month, closing, paying, and what comes back later. Added by hand (batch 26). */
class CommissionTest extends TestCase
{
    use CommissionSetup;
    use RefreshDatabase;

    public function test_nothing_at_the_start_and_the_most_exact_rule_counts(): void
    {
        $this->bill([[$this->haircut, $this->shirin], [$this->facial, $this->mitu]]);
        $this->assertSame([0, 0], [$this->total('2026-12', $this->shirin), $this->total('2026-12', $this->mitu)]);

        $this->rule('all', 'percent', 1000);
        $this->assertSame([2000, 10000], [$this->total('2026-12', $this->shirin), $this->total('2026-12', $this->mitu)]);
        $this->rule('kind', 'percent', 2000, null, ['kind' => 'hair']);
        $this->assertSame(4000, $this->total('2026-12', $this->shirin));
        $this->rule('service', 'fixed', 5000, null, ['service_id' => $this->haircut->id]);
        $this->assertSame(5000, $this->total('2026-12', $this->shirin));
        // What was agreed with a person goes before what holds for all, however exact that is.
        $this->rule('all', 'percent', 4000, $this->shirin);
        $this->assertSame(8000, $this->total('2026-12', $this->shirin));
        // The latest that has begun; one that begins tomorrow waits.
        $this->rule('all', 'percent', 5000, $this->shirin, ['starts_on' => '2026-12-22']);
        $this->rule('all', 'percent', 9000, $this->shirin, ['starts_on' => '2026-12-23']);
        $this->assertSame(10000, $this->total('2026-12', $this->shirin));
        // Nothing is a rule too.
        $none = $this->rule('service', 'percent', 0, $this->shirin, ['service_id' => $this->haircut->id]);
        $this->assertSame(0, $this->total('2026-12', $this->shirin));
        Rules::takeBack($none, (string) $this->salonOwner->id);
        $this->assertSame(10000, $this->total('2026-12', $this->shirin));
        $this->assertSame('same_day', $this->refused(fn () => $this->rule('all', 'percent', 1, $this->shirin, ['starts_on' => '2026-12-22'])));
        $this->assertSame('taken_back', $this->refused(fn () => Rules::takeBack($none, (string) $this->salonOwner->id)));
        $this->assertSame('service', $this->refused(fn () => $this->rule('service', 'percent', 1, null, ['service_id' => (string) Str::uuid()])));
    }

    public function test_a_percent_of_what_was_really_paid_and_the_parts_of_a_package(): void
    {
        $this->rule('all', 'percent', 1000);
        $this->bill([[$this->facial, $this->mitu, '25']]);
        $this->assertSame(7500, $this->total('2026-12', $this->mitu));

        // Bridal package of ৳12,000: 200 and 1,000 are its usual prices, so 2,000 and 10,000 of it.
        $this->rule('kind', 'percent', 2000, null, ['kind' => 'hair']);
        $this->bill([[$this->bridal, $this->shirin]]);
        $line = Reckon::month($this->salon, '2026-12')[$this->shirin->id]['lines'][0];
        $this->assertCount(2, $line['rules']);
        $this->assertSame(1200000, array_sum(array_column($line['rules'], 'net')));
        // 20% of the hair part and 10% of the face part.
        $hair = $line['rules'][0]['net'];
        $this->assertEqualsWithDelta(200000, $hair, 100);
        $this->assertSame(Rules::share($hair, 2000, 10000) + Rules::share(1200000 - $hair, 1000, 10000), $line['amount_paisa']);
        // A sum for every service is paid once for the package; a rule of its own counts for the whole.
        $this->rule('all', 'fixed', 10000, $this->shirin);
        $this->assertSame(10000, $this->total('2026-12', $this->shirin));
        $this->rule('service', 'percent', 500, $this->shirin, ['service_id' => $this->bridal->id]);
        $this->assertSame(60000, $this->total('2026-12', $this->shirin));
    }

    public function test_closing_keeps_the_figures_and_writes_what_is_owed(): void
    {
        $this->rule('all', 'percent', 1000);
        $this->bill([[$this->haircut, $this->shirin], [$this->facial, $this->mitu]]);
        $owner = (string) $this->salonOwner->id;
        $this->assertSame('too_early', $this->refused(fn () => $this->close('2026-12')));
        $this->clockAt('2026-12-31 21:00');
        Months::change($this->salon, $this->mitu, '2026-12', 50000, 'ভালো কাজ', (string) Str::uuid(), $owner);
        $key = (string) Str::uuid();
        $less = Months::change($this->salon, $this->mitu, '2026-12', -10000, 'আয়না ভেঙেছে', $key, $owner);
        $this->assertSame($less->id, Months::change($this->salon, $this->mitu, '2026-12', -10000, 'আয়না ভেঙেছে', $key, $owner)->id);
        $this->assertSame('moved', $this->refused(fn () => Months::close($this->salon, '2026-12', 1, $owner)));
        $this->close('2026-12');

        $this->assertSame([52000, -2000, -50000, 0], [$this->balance('5140'), $this->balance('2020', $this->shirin->party_id), $this->balance('2020', $this->mitu->party_id), $this->balance('1010') - 120000]);
        $sheet = CommissionSheet::query()->where('staff_id', $this->mitu->id)->sole();
        $this->assertSame(['here', 10000, 40000, 50000], [$sheet->by, $sheet->services_paisa, $sheet->changes_paisa, $sheet->total_paisa]);
        $this->assertSame('2026-12-31', $sheet->voucher->voucher_date->toDateString());
        $this->assertStringStartsWith('CO-', $sheet->voucher->number);
        // The figures do not move any more, whatever is written now.
        $this->rule('all', 'percent', 9000, $this->mitu);
        $this->assertSame(50000, $sheet->refresh()->total_paisa);
        $this->assertSame('closed', $this->refused(fn () => Months::change($this->salon, $this->mitu, '2026-12', 100, 'আরও', (string) Str::uuid(), $owner)));
        $this->assertSame('closed', $this->refused(fn () => $this->close('2026-12')));
        // Nobody's earnings in the change log.
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'service.salon.commission%')->get();
        $this->assertGreaterThan(4, $log->count());
        $this->assertStringNotContainsString('50000', $log->toJson());
        $this->assertStringNotContainsString('৫০০', json_encode($log->pluck('summary'), JSON_UNESCAPED_UNICODE));
    }

    public function test_paying_in_parts_and_taking_it_back_from_any_page(): void
    {
        $this->rule('all', 'percent', 1000);
        $this->bill([[$this->facial, $this->mitu]]);
        $this->clockAt('2027-01-02 10:00');
        $month = $this->close('2026-12');
        $owner = (string) $this->salonOwner->id;
        $pay = fn (int $paisa, ?string $key = null) => Payments::pay($this->salon, $this->mitu, $paisa, ['account_id' => $this->cash(), 'day' => '2027-01-02', 'key' => $key ?? (string) Str::uuid()], $owner);
        $this->assertSame('more_than_open', $this->refused(fn () => $pay(10001)));
        $key = (string) Str::uuid();
        $first = $pay(4000, $key);
        $this->assertSame($first->id, $pay(4000, $key)->id);
        $pay(6000);
        $this->assertSame([0, 0, 90000], [Payments::open($this->salon)[$this->mitu->id], $this->balance('2020'), $this->balance('1010')]);
        $this->assertStringStartsWith('CP-', $first->voucher->number);
        $this->assertSame('more_than_open', $this->refused(fn () => $pay(1)));
        $this->assertSame('paid', $this->refused(fn () => Months::open($month, 'ভুল ধরা পড়েছে মাসে', $owner)));

        Vouchers::reverse($first->voucher, 'ভুল মানুষকে লেখা হয়েছে', $owner);
        $this->assertSame([4000, 1], [Payments::open($this->salon)[$this->mitu->id], CommissionPayment::query()->standing()->count()]);
        Payments::undo(CommissionPayment::query()->standing()->sole(), 'এটাও ভুল লেখা হয়েছে', $owner);

        // The voucher of the month goes only with the month.
        try {
            Vouchers::reverse(CommissionSheet::query()->sole()->voucher, 'আলাদা করে ফেরত নেওয়া', $owner);
            $this->fail('reversed alone');
        } catch (VoucherException $e) {
            $this->assertSame(__('salon_commission.errors.from_month'), $e->getMessage());
        }

        Months::open($month, 'ভুল ধরা পড়েছে মাসে', $owner);
        $this->assertSame([0, 0, 0], [$this->balance('5140'), $this->balance('2020'), CommissionSheet::query()->count()]);
        $this->assertSame('not_last', $this->refused(fn () => Months::open($month, 'আবার খোলা হচ্ছে মাস', $owner)));
        $this->close('2026-12');
        $this->assertSame(-10000, $this->balance('2020', $this->mitu->party_id));
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'salon_commission')->where('status', Voucher::POSTED)->count());
    }

    /** Batch 28: goods came back, a month was closed, and the return is cancelled: the commission is there again in the open month, once. */
    public function test_a_return_cancelled_after_the_month_was_closed_is_a_plus_of_the_open_month(): void
    {
        $this->rule('all', 'percent', 1000);
        [$first, $second] = [$this->bill([[$this->facial, $this->mitu]]), $this->bill([[$this->facial, $this->mitu]])];
        $back = fn (SalonBill $b, string $qty) => SalesService::createReturn($this->salon, $b->voucher, ['voucher_date' => now('Asia/Dhaka')->toDateString(), 'return_reason' => 'কাজ পছন্দ হয়নি', 'lines' => [(string) $b->lines()->first()->voucher_line_id => ['qty' => $qty]], 'refunds' => [['account_id' => $this->cash(), 'amount' => (string) (1000 * (float) $qty)]]], (string) $this->salonOwner->id);
        $now = fn (string $month) => Reckon::month($this->salon, $month)[$this->mitu->id] ?? null;
        // A part was back already when December was closed; the other bill comes back in January.
        $early = $back($second, '0.5');
        $this->assertSame(15000, $now('2026-12')['total']);
        $this->clockAt('2027-01-05 10:00');
        $this->close('2026-12');
        $this->assertNull($now('2027-01'));
        $late = $back($first, '1');
        $this->assertSame([10000, -10000], [$now('2027-01')['back'], $now('2027-01')['total']]);
        $this->clockAt('2027-02-01 10:00');
        $this->close('2027-01');
        $this->assertNull($now('2027-02'));

        SalesService::reverseReturn($late, 'ভুল বিলে ফেরত লেখা', (string) $this->salonOwner->id);
        SalesService::reverseReturn($early, 'ভুল বিলে ফেরত লেখা', (string) $this->salonOwner->id);
        $this->assertSame([-15000, 15000], [$now('2027-02')['back'], $now('2027-02')['total']]);
        $this->actingAs($this->salonOwner)->get(route('panel.salon_commission.show', [$this->mitu, 'month' => '2027-02']))->assertOk()->assertSee('ফেরত বাতিল হয়েছে')->assertSee('৳১০০.০০');

        // Closed with that in it, nothing is left over; back once more counts once more.
        $this->clockAt('2027-03-01 10:00');
        $this->close('2027-02');
        $this->assertNull($now('2027-03'));
        $this->assertSame(-20000, $this->balance('2020', $this->mitu->party_id));
        $back($first, '1');
        $this->assertSame(-10000, $now('2027-03')['total']);
    }

    public function test_a_bill_reversed_later_is_a_minus_and_a_late_name_a_plus_of_the_next_month(): void
    {
        $this->rule('all', 'percent', 1000);
        $gone = $this->bill([[$this->facial, $this->mitu]]);
        $late = $this->bill([[$this->haircut, null]]);
        $this->clockAt('2027-01-05 10:00');
        $this->close('2026-12');
        $owner = (string) $this->salonOwner->id;
        Bills::reverse($gone, 'গ্রাহক সেবা নেননি আসলে', $owner);
        Bills::setStaff($late->lines()->first(), (string) $this->shirin->id);
        $this->bill([[$this->haircut, $this->mitu]]);

        $now = Reckon::month($this->salon, '2027-01');
        $this->assertSame([2000, 10000, -8000], [$now[$this->mitu->id]['services'], $now[$this->mitu->id]['back'], $now[$this->mitu->id]['total']]);
        $this->assertSame(['late', 2000], [$now[$this->shirin->id]['lines'][0]['kind'], $now[$this->shirin->id]['total']]);
        $this->clockAt('2027-02-01 10:00');
        $this->close('2027-01');
        // 10,000 less 8,000: what is over is taken off again.
        $this->assertSame([-2000, 2000], [$this->balance('2020', $this->mitu->party_id), Payments::open($this->salon)[$this->mitu->id]]);
        $this->assertSame([], Reckon::month($this->salon, '2027-02'));

        // An empty month is closed along; one with something in it has to be closed first.
        $this->clockAt('2027-03-31 10:00');
        $this->bill([[$this->haircut, $this->mitu]]);
        $this->close('2027-03');
        $this->assertSame('2027-03', Months::lastClosed($this->salon));
        $this->clockAt('2027-04-10 10:00');
        $this->bill([[$this->haircut, $this->mitu]]);
        $this->clockAt('2027-05-31 10:00');
        $this->bill([[$this->haircut, $this->mitu]]);
        $this->assertSame('earlier_open', $this->refused(fn () => $this->close('2027-05')));
    }
}
