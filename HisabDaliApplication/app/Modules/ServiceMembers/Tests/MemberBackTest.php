<?php

namespace App\Modules\ServiceMembers\Tests;

use App\Modules\ServiceMembers\Support\MemberOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M81.16 What goes back of a membership is never more than its part of what was really paid. Added by hand (batch 48, review). */
class MemberBackTest extends TestCase
{
    use MemberTestSetup;
    use RefreshDatabase;

    public function test_less_was_paid_than_the_price(): void
    {
        $row = MemberOrders::place($this->buyer, 60000);
        $payment = MemberOrders::pay($row, ['method' => 'bkash', 'sender_account' => '01711000001', 'txn_id' => 'BKLESS0001', 'paid_on' => now('Asia/Dhaka')->toDateString()], (string) $this->buyer->getKey());
        // The admin let him have it for 240 of the 600 taka: 20 a month. 11 months have not begun.
        MemberOrders::approve($payment, 24000, 'বাকিটা মাফ করা হলো', null, null);
        $back = MemberOrders::unused($row->refresh());
        $this->assertSame([11, 22000], [$back['months'], $back['paisa']]);
    }
}
