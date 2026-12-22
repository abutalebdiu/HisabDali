<?php

namespace App\Modules\Vehicles\Tests;

use App\Modules\Vehicles\Support\RegNo;
use PHPUnit\Framework\TestCase;

/** M37.01 One key for a number in Bangla or English. Added by hand (batch 21). */
class RegNoTest extends TestCase
{
    public function test_bangla_and_english_ways_are_the_same_number(): void
    {
        foreach ([
            'DHAKAMETROTHA112345' => ['ঢাকা মেট্রো-থ ১১-২৩৪৫', 'ঢাকা মেট্রো-থ-১১-২৩৪৫', 'ঢাকা  মেট্রো থ১১ – ২৩৪৫', 'Dhaka Metro-Tha 11-2345', 'DHAKA METRO THA 112345', 'dhaka-metro-tha-১১-2345'],
            'DHAKATHA112345' => ['ঢাকা থ ১১-২৩৪৫', 'Dhaka Tha 11-2345'],
            'CTGMETROGA120001' => ['চট্ট মেট্রো-গ ১২-০০০১', 'চট্টগ্রাম মেট্রো গ ১২-০০০১', 'Chattogram Metro-GA 12-0001', 'CHITTAGONG METRO GA 12-0001'],
            'COXSBAZARBHA027777' => ['কক্সবাজার-ভ ০২-৭৭৭৭', "Cox's Bazar VA 02-7777"],
            'BRAHMANBARIAHA110099' => ['ব্রাহ্মণবাড়িয়া-হ ১১-০০৯৯', 'Brahmanbaria Ha 11-0099'],
        ] as $key => $ways) {
            foreach ($ways as $way) {
                $this->assertSame($key, RegNo::key($way), $way);
            }
        }
    }

    public function test_different_numbers_stay_apart(): void
    {
        $keys = array_map(fn (string $n) => RegNo::key($n), ['ঢাকা থ ১১-২৩৪৫', 'ঢাকা ঠ ১১-২৩৪৫', 'ঢাকা মেট্রো থ ১১-২৩৪৫', 'গাজীপুর থ ১১-২৩৪৫', 'ঢাকা থ ১১-২৩৪৬', 'ঢাকা ট ১১-২৩৪৫', 'ঢাকা ত ১১-২৩৪৫', 'ঢাকা ড ১১-২৩৪৫', 'ঢাকা দ ১১-২৩৪৫', 'ঢাকা ঢ ১১-২৩৪৫']);
        $this->assertCount(10, array_unique($keys));
        $this->assertNull(RegNo::key(null));
        $this->assertNull(RegNo::key(' - '));
        $this->assertSame('ঢাকা মেট্রো-থ ১১-২৩৪৫', RegNo::clean('  ঢাকা  মেট্রো - থ ১১ – ২৩৪৫ '));
        // Every place and letter has a key in Latin letters, once.
        $all = [];
        foreach ((new \ReflectionClass(RegNo::class))->getConstant('LETTERS') as $letter => $key) {
            $this->assertSame($key, RegNo::key($letter));
            $all[] = $key;
        }
        $this->assertSame(count($all), count(array_unique($all)));
        foreach ((new \ReflectionClass(RegNo::class))->getConstant('PLACES') as $place => $key) {
            $this->assertSame($key, RegNo::key($place), $place);
        }
    }
}
