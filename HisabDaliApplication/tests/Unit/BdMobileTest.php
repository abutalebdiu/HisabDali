<?php

namespace Tests\Unit;

use App\Rules\BdMobile;
use PHPUnit\Framework\TestCase;

class BdMobileTest extends TestCase
{
    public function test_valid_numbers_pass(): void
    {
        foreach (['01712345678', '০১৭১২৩৪৫৬৭৮', '+8801312345678', '8801912345678', '০১৫ ১২৩৪ ৫৬৭৮'] as $number) {
            $this->assertTrue(BdMobile::passes($number), $number);
        }
    }

    public function test_invalid_numbers_fail(): void
    {
        foreach (['', '0171234567', '017123456789', '01212345678', '+8811712345678', 'abc', '০১৭১২৩৪৫৬৭ক', null, 1712345678] as $number) {
            $this->assertFalse(BdMobile::passes($number), var_export($number, true));
        }
    }
}
