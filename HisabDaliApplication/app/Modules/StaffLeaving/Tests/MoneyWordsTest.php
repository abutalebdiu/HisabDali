<?php

namespace App\Modules\StaffLeaving\Tests;

use App\Modules\AiDrafts\Support\SpokenNumbers;
use App\Modules\StaffLeaving\Support\MoneyWords;
use PHPUnit\Framework\TestCase;

/** M79.11 Sums in words. Added by hand (batch 26). */
class MoneyWordsTest extends TestCase
{
    public function test_taka_and_paisa_in_both_languages(): void
    {
        $this->assertSame('পঁচিশ হাজার তিনশত টাকা পঞ্চাশ পয়সা মাত্র', MoneyWords::of(2530050, 'bn'));
        $this->assertSame('Twenty-five thousand three hundred taka and fifty paisa only', MoneyWords::of(2530050, 'en'));
        $this->assertSame(['শূন্য টাকা মাত্র', 'Zero taka only'], [MoneyWords::of(0, 'bn'), MoneyWords::of(0, 'en')]);
        $this->assertSame('বারো কোটি চৌত্রিশ লাখ ছাপ্পান্ন হাজার সাতশত ঊননব্বই টাকা এক পয়সা মাত্র', MoneyWords::of(12345678901, 'bn'));
        $this->assertSame('One hundred twenty crore one taka only', MoneyWords::of(120000000100, 'en'));
    }

    public function test_no_bangla_word_stands_for_two_numbers_and_known_ones_read_back(): void
    {
        $words = array_map(fn (int $n) => MoneyWords::number($n, 'bn'), range(0, 99));
        $this->assertCount(100, array_unique($words));

        foreach ([1, 5, 8, 12, 15, 21, 25, 30, 35, 40, 45, 50, 55, 60, 70, 75, 80, 85, 90, 4000, 25000, 500000] as $n) {
            $this->assertSame((string) $n, SpokenNumbers::read(MoneyWords::number($n, 'bn')));
        }
    }
}
