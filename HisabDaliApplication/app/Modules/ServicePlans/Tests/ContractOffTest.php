<?php

namespace App\Modules\ServicePlans\Tests;

use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\BillFigures;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Models\ServiceQuoteLine;
use App\Modules\ServicePlans\Models\ServiceContract;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 What a yearly contract takes off extra work on its visits comes off the bill by itself. Added by hand (batch 51). */
class ContractOffTest extends TestCase
{
    use ContractTestSetup;
    use RefreshDatabase;

    /** A visit of a contract with 10% off labour and 5% off parts, begun. */
    private function atWork(): ServiceBooking
    {
        $c = $this->running($this->package(['labour_bp' => 1000, 'parts_bp' => 500]));
        $booking = Bookings::confirm((string) $this->cool->business_id, ($b = $this->visitOf($c))->number, $this->asProvider());
        $this->travelTo($b->refresh()->starts_at);
        $booking->forceFill(['state' => ServiceBooking::STARTED, 'started_at' => now()])->save();

        return $booking->refresh();
    }

    /** @param list<array{0: string, 1: string, 2: string, 3: int}> $lines [kind, name, quantity, taka for one] */
    private function quote(ServiceBooking $b, array $lines, string $state = ServiceQuote::APPROVED): ServiceQuote
    {
        $sum = fn (?string $kind) => array_sum(array_map(fn (array $l) => $kind === null || $l[0] === $kind ? (int) $l[2] * $l[3] * 100 : 0, $lines));
        $q = new ServiceQuote;
        $q->forceFill(['service_booking_id' => $b->getKey(), 'no' => 1, 'state' => $state, 'labour_paisa' => $sum('labour'), 'parts_paisa' => $sum('part'), 'total_paisa' => $sum(null), 'sent_at' => now(), 'form_key' => (string) Str::uuid()])->save();

        foreach ($lines as $i => $l) {
            (new ServiceQuoteLine)->forceFill(['service_quote_id' => $q->getKey(), 'kind' => $l[0], 'name' => $l[1], 'unit' => 'টি', 'qty' => $l[2], 'unit_paisa' => $l[3] * 100, 'amount_paisa' => (int) $l[2] * $l[3] * 100, 'position' => $i])->save();
        }

        return $q;
    }

    private function done(ServiceBooking $b): ServiceBill
    {
        return DB::transaction(function () use ($b) {
            $b->forceFill(['state' => ServiceBooking::DONE, 'done_at' => now(), 'result' => 'work'])->save();

            return Bills::make($b);
        });
    }

    public function test_extra_work_is_less_by_the_contract_and_everything_follows(): void
    {
        $this->rules(['commission_on' => 1, 'commission_percent' => 10, 'commission_base' => 'all']);
        $b = $this->atWork();
        $q = $this->quote($b, [['labour', 'গ্যাস ভরা', '1', 1000], ['part', 'ক্যাপাসিটর', '3', 333]], ServiceQuote::SENT);
        // The buyer reads the sum after the discount before saying yes: 1000 + 999 - 100 - 49.95.
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee('৳১,৮৪৯.০৫')->assertSee('৳১৪৯.৯৫')->assertSee('সদস্যপদের ছাড় এর সাথে যোগ হয় না');
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('দাম পুরোটাই লিখুন');
        $q->forceFill(['state' => ServiceQuote::APPROVED])->save();
        $bill = $this->done($b);
        $this->assertSame([100000, 99900, 14995, 4995, 184905, 184905, 18491], [$bill->labour_paisa, $bill->parts_paisa, $bill->less_paisa, $bill->less_parts_paisa, $bill->total_paisa, $bill->commission_base_paisa, $bill->commission_paisa]);
        $line = $bill->lines()->where('kind', 'less')->sole();
        $this->assertSame(-14995, $line->amount_paisa);
        $this->assertStringContainsString('মজুরিতে ১০%, পার্টসে ৫%', $line->name_bn);
        $this->assertStringContainsString(ServiceContract::query()->sole()->number, (string) $line->name_en);
        $this->asBuyer()->get(route('services.booking.bill', $b->number))->assertOk()->assertSee($line->name_bn);
        $this->buyer->forceFill(['locale' => 'en'])->save();
        $this->asBuyer($this->buyer->refresh())->withSession(['locale' => 'en'])->get(route('services.booking.bill', $b->number))->assertOk()->assertDontSee('service_contracts.');
    }

    public function test_the_books_of_the_provider_get_each_share_and_undoing_works(): void
    {
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        $b = $this->atWork();
        $this->quote($b, [['labour', 'গ্যাস ভরা', '1', 1000], ['part', 'ক্যাপাসিটর', '3', 333], ['part', 'পাইপ', '1', 101]]);
        JobBooks::confirmed($b);
        $bill = $this->done($b);
        $payment = Bills::take($bill, 'cash', $bill->total_paisa, null, (string) Str::uuid(), null);
        $this->freshAccess();
        auth('web')->logout();
        JobBooks::again($this->cool->business, $b->refresh());
        // 1000 + 999 + 101 = 2100, less 100 and 55.
        $sale = Voucher::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->where('voucher_type', 'sale')->sole();
        $this->assertSame([194500, 15500, 194500], [(int) $sale->total_paisa, (int) $sale->lines()->withoutGlobalScopes()->sum('discount_paisa'), $bill->total_paisa]);
        $this->assertSame([10000, 4995, 505], $sale->lines()->withoutGlobalScopes()->where('line_kind', 'item')->orderBy('line_no')->pluck('discount_paisa')->map(intval(...))->all());
        Bills::undo($payment, 'ভুল', null);
        $this->assertSame([ServiceBill::DUE, 194500], [$bill->refresh()->state, $bill->left()]);
    }

    public function test_only_while_the_contract_runs_on_the_day_of_the_work(): void
    {
        $b = $this->atWork();
        $this->quote($b, [['labour', 'গ্যাস ভরা', '1', 1000]]);
        $less = fn (array $over = []) => BillFigures::work($b->refresh())['less_paisa'];
        $c = ServiceContract::query()->sole();
        $this->assertSame(10000, $less());
        // Its last day was yesterday; ended early before the work began, and after it.
        $was = $c->getAttributes();
        $c->forceFill(['ends_on' => $b->started_at->copy()->subDay()->toDateString(), 'state' => ServiceContract::ENDED])->save();
        $this->assertSame(0, $less());
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee('চুক্তির ছাড় এই কাজে বসবে না')->assertDontSee('দাম পুরোটাই লিখুন');
        $c->forceFill(['ends_on' => $was['ends_on'], 'state' => ServiceContract::CANCELLED, 'closed_at' => $b->started_at->copy()->subHour()])->save();
        $this->assertSame(0, $less());
        $c->forceFill(['closed_at' => $b->started_at->copy()->addHour()])->save();
        $this->assertSame(10000, $less());
        // A bill that is written stays, whatever becomes of the contract.
        $bill = $this->done($b);
        $c->forceFill(['terms' => ['labour_bp' => 0] + (array) $c->terms])->save();
        $this->assertSame(90000, Bills::make($b)->refresh()->total_paisa);
        $this->assertTrue($bill->is(Bills::make($b)));
    }

    public function test_a_visit_without_extra_work_costs_nothing_and_a_member_has_one_discount(): void
    {
        $b = $this->atWork();
        $this->assertSame([0, 0], [BillFigures::work($b)['total_paisa'], BillFigures::work($b)['less_paisa']]);
        // Whatever stood in the terms of a visit, the contract is the one that counts, once.
        $b->forceFill(['terms' => ['less_bp' => 2000] + (array) $b->terms])->save();
        $this->quote($b, [['labour', 'গ্যাস ভরা', '1', 1000]]);
        $f = BillFigures::work($b->refresh());
        $this->assertSame([10000, 1], [$f['less_paisa'], count(array_filter($f['lines'], fn ($l) => $l['kind'] === 'less'))]);
    }
}
