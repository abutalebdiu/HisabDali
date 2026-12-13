<?php

namespace Tests\Unit;

use App\Support\FieldRules;
use PHPUnit\Framework\TestCase;

class FieldRulesTest extends TestCase
{
    private function nameMatches(string $name): bool
    {
        $regex = substr(FieldRules::personName()[3], strlen('regex:'));

        return preg_match($regex, $name) === 1;
    }

    public function test_bangla_and_english_names_pass(): void
    {
        foreach (['করিম মিয়া', 'Md. Abu Taleb', "O'Neil", 'র‍্যাব', 'শ্রী অরবিন্দ', 'উৎস', 'Hasan-Ali'] as $name) {
            $this->assertTrue($this->nameMatches($name), $name);
        }
    }

    public function test_digits_and_symbols_in_names_fail(): void
    {
        foreach (['করিম১২', 'Karim12', '৳করিম', 'ক<b>', 'a@b'] as $name) {
            $this->assertFalse($this->nameMatches($name), $name);
        }
    }

    public function test_money_and_quantity_limits_follow_the_srs(): void
    {
        $this->assertSame(['numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'], FieldRules::money());
        $this->assertSame(['numeric', 'decimal:0,3', 'min:0.001', 'max:99999999999.999'], FieldRules::quantity());
    }
}
