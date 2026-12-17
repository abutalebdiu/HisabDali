<?php

namespace App\Modules\Vat\Tests;

use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatMath;
use App\Modules\Vat\Support\VatParties;
use PHPUnit\Framework\TestCase;

/**
 * M13.18 VAT arithmetic in paisa, without the database. Hand-written; not
 * run in the build sandbox (no vendor/).
 */
class VatMathTest extends TestCase
{
    public function test_vat_on_top_of_the_price(): void
    {
        // ৳1,050.00 at 15% → ৳157.50.
        $this->assertSame(15750, VatMath::vat(105000, 1500, false));
        // ৳0.03 at 15% → 0.45 paisa → 0 (half away from zero rounds 0.45 down).
        $this->assertSame(0, VatMath::vat(3, 1500, false));
        // ৳0.10 at 15% → 1.5 paisa → 2.
        $this->assertSame(2, VatMath::vat(10, 1500, false));
        $this->assertSame(0, VatMath::vat(105000, 0, false));
    }

    public function test_vat_inside_the_price(): void
    {
        // ৳1,050.00 with 15% inside: 105000 × 15 / 115 = 13695.65 → 13696.
        $this->assertSame(13696, VatMath::vat(105000, 1500, true));
        // ৳115.00 with 15% inside → exactly ৳15.00.
        $this->assertSame(1500, VatMath::vat(11500, 1500, true));
        $this->assertSame(10000, VatMath::valueWithoutVat(11500, 1500, true));
        $this->assertSame(11500, VatMath::withVat(10000, 1500, false));
    }

    public function test_percent_text_to_hundredths(): void
    {
        $this->assertSame(1500, VatMath::hundredths('15.00'));
        $this->assertSame(750, VatMath::hundredths('7.5'));
        $this->assertSame(0, VatMath::hundredths('0'));
    }

    public function test_return_share_adds_up(): void
    {
        // 4 of 10: 15750 × 4 / 10 = 6300.
        $this->assertSame(6300, VatMath::share(15750, 4, 10));
        $this->assertSame(0, VatMath::share(15750, 0, 10));
    }

    public function test_the_off_answer_of_the_contract(): void
    {
        $none = VatBook::none();
        $this->assertSame('none', $none['kind']);
        $this->assertSame(0, $none['vat_paisa']);
        $this->assertNull($none['rate_id']);
    }

    public function test_bin_digits_are_cleaned(): void
    {
        $this->assertSame('0001234560101', VatParties::clean('০০০-১২৩-৪৫৬-০১০১'));
        $this->assertNull(VatParties::clean(' - '));
    }
}
