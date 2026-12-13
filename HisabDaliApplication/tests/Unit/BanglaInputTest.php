<?php

namespace Tests\Unit;

use App\Support\BanglaInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BanglaInputTest extends TestCase
{
    public static function numbers(): array
    {
        return [
            'english' => ['500', '500'],
            'bangla' => ['৫০০', '500'],
            'mixed digits' => ['৫0০', '500'],
            'bangla with comma and decimal' => ['১২,৫০০.৫', '12500.5'],
            'indian grouping' => ['১২,৩৪,৫৬৭.৮৯', '1234567.89'],
            'spaces' => [' ১ ৫০০ ', '1500'],
            'negative' => ['-৫০', '-50'],
            'arabic-indic digits' => ['٥٠٠', '500'],
            'zero width space' => ["৫\u{200B}০০", '500'],
            'letters stay so the rule rejects them' => ['১২a', '12a'],
            'empty' => ['', ''],
        ];
    }

    #[DataProvider('numbers')]
    public function test_number_converts_bangla_digits(string $typed, string $expected): void
    {
        $this->assertSame($expected, BanglaInput::number($typed));
    }

    public function test_non_strings_pass_through(): void
    {
        $this->assertNull(BanglaInput::number(null));
        $this->assertSame(500, BanglaInput::number(500));
        $this->assertSame(['৫'], BanglaInput::number(['৫']));
    }

    public static function mobiles(): array
    {
        return [
            'local' => ['01712345678', '+8801712345678'],
            'bangla digits' => ['০১৭১২৩৪৫৬৭৮', '+8801712345678'],
            'bangla with hyphen' => ['০১৭১২-৩৪৫৬৭৮', '+8801712345678'],
            'spaces' => ['017 1234 5678', '+8801712345678'],
            'with 880' => ['8801712345678', '+8801712345678'],
            'with +880' => ['+880 1712-345678', '+8801712345678'],
            'with 00880' => ['008801712345678', '+8801712345678'],
            'too short stays short' => ['0171234567', '0171234567'],
        ];
    }

    #[DataProvider('mobiles')]
    public function test_mobile_is_normalised(string $typed, string $expected): void
    {
        $this->assertSame($expected, BanglaInput::mobile($typed));
    }

    public function test_text_is_cleaned_but_digits_are_kept(): void
    {
        $this->assertSame('করিম মিয়া', BanglaInput::text("  করিম   মিয়া\u{200B} "));
        $this->assertSame('ওয়ার্ড ১২', BanglaInput::text('ওয়ার্ড ১২'));
        // Legacy khanda-ta sequence becomes ৎ.
        $this->assertSame("উ\u{09CE}স", BanglaInput::text("উ\u{09A4}\u{09CD}\u{200D}স"));
        // ZWNJ is kept.
        $this->assertSame("ক\u{200C}খ", BanglaInput::text("ক\u{200C}খ"));
    }
}
