<?php

namespace App\Modules\SalonCustomers\Tests;

use App\Models\Voucher;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Tests\SalonSetup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M42.06 A salon with past bills and bookings for the tests of customers and reminders. Tuesday 2026-12-22, 12:00 in Dhaka. Added by hand (batch 26). */
trait CustomerSetup
{
    use SalonSetup;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpSalon();
    }

    /** A bill of the past, written straight into the tables: only what the history reads. */
    protected function billOn(string $day, Party $party, SalonService $service, ?SalonStaff $staff = null, int $paisa = 20000, string $state = 'open'): SalonBill
    {
        $voucher = new Voucher;
        $voucher->forceFill(['business_id' => $this->salon->getKey(), 'voucher_type' => 'sale', 'number' => 'SL-T-'.Str::random(6), 'voucher_date' => $day, 'status' => 'posted', 'subtotal_paisa' => $paisa, 'total_paisa' => $paisa, 'party_id' => $party->getKey(), 'created_by' => $this->salonOwner->getKey()])->save();
        $bill = new SalonBill;
        $bill->forceFill(['business_id' => $this->salon->getKey(), 'voucher_id' => $voucher->getKey(), 'party_id' => $party->getKey(), 'day' => $day, 'state' => $state, 'total_paisa' => $paisa, 'form_key' => (string) Str::uuid()])->save();
        DB::table('salon_bill_lines')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->salon->getKey(), 'salon_bill_id' => $bill->getKey(), 'line_no' => 1, 'kind' => 'service', 'service_id' => $service->getKey(), 'item_id' => $service->item_id,
            'staff_id' => $staff?->getKey(), 'name' => $service->name_bn, 'qty' => 1, 'price_paisa' => $paisa, 'net_paisa' => $paisa, 'created_at' => now(), 'updated_at' => now()]);

        return $bill;
    }

    /** A booking for a customer, made on $made (now when empty). */
    protected function booking(string $day, string $time, ?Party $party = null, ?SalonService $service = null, ?string $made = null, array $more = []): Appointment
    {
        $visit = Visits::book($this->salon, $more + ['key' => (string) Str::uuid(), 'party_id' => ($party ?? $this->salma)->getKey(), 'day' => $day, 'lines' => [['service_id' => ($service ?? $this->haircut)->getKey(), 'staff_id' => $this->shirin->getKey()]], 'time' => $time], (string) $this->salonOwner->getKey())['visit'];
        DB::table('appointments')->where('id', $visit->getKey())->update(['created_at' => CarbonImmutable::parse($made ?? now('Asia/Dhaka')->toDateTimeString(), 'Asia/Dhaka')->utc()]);

        return $visit->fresh();
    }
}
