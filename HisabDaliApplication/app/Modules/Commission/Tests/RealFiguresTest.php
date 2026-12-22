<?php

namespace App\Modules\Commission\Tests;

use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M17.08 with M18.05: commission is counted on what the buyer really took. Added by hand (batch 14). */
class RealFiguresTest extends TestCase
{
    use CommissionTestSetup;
    use RefreshDatabase;

    public function test_commission_follows_what_was_taken(): void
    {
        $this->rule('10');
        $this->visitor();
        $part = $this->sent();
        $line = (string) $part->lines->sole()->id;
        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId, ['took' => [$line => 2000], 'rates' => [$line => 10000]]);
        // 2 kg at ৳100: 10 % of ৳200, not of ৳550 and not of the delivery charge.
        $this->assertSame(['commission' => 2000], array_filter($this->kinds()));
    }
}
