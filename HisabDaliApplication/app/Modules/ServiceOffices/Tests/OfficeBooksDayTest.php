<?php

namespace App\Modules\ServiceOffices\Tests;

use App\Models\Voucher;
use App\Modules\ServiceBills\Support\Bills;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 A paid bill goes into the own books of the office also when the day it was paid on is closed there. Added by hand (batch 48, review). */
class OfficeBooksDayTest extends TestCase
{
    use OfficeTestSetup;
    use RefreshDatabase;

    public function test_the_day_it_was_paid_is_closed_in_the_own_books(): void
    {
        $shop = BusinessSetup::create($this->boss, ['name' => 'আলো ট্রেডিং হাউস', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->office->forceFill(['business_id' => $shop->id])->save();
        $bill = $this->done($this->begun());
        Bills::take($bill, 'cash', 50000, null, (string) Str::uuid(), null);
        $day = now('Asia/Dhaka')->toDateString();
        $this->travel(3)->days();
        $shop->forceFill(['lock_date' => $day])->save();
        $this->asBuyer($this->boss)->post(route('account.service_offices.bills.write', [$this->office, $bill]))->assertSessionHasNoErrors()->assertRedirect();
        $voucher = Voucher::withoutGlobalScope('business')->where('business_id', $shop->id)->where('voucher_type', 'expense')->sole();
        $this->assertSame([50000, now('Asia/Dhaka')->toDateString()], [(int) $voucher->total_paisa, $voucher->voucher_date->toDateString()]);
    }
}
