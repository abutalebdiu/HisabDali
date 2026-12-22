<?php

namespace App\Modules\OnlineStock\Tests;

use App\Modules\OnlineStock\Support\OnlineMath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M09.05 The sums of online stock, without a database. Written by hand (batch 11). */
class OnlineMathTest extends TestCase
{
    public function test_a_store_is_split_into_open_online_and_reserved(): void
    {
        $this->assertSame(['on_hand' => 100, 'reserved' => 20, 'online' => 30, 'open' => 50, 'short' => 0], OnlineMath::split(100, 20, OnlineMath::FIXED, 30));
        $this->assertSame(['on_hand' => 100, 'reserved' => 20, 'online' => 70, 'open' => 80, 'short' => 0], OnlineMath::split(100, 20, OnlineMath::SHARED, 99, 10));
        $this->assertSame(['on_hand' => 100, 'reserved' => 0, 'online' => 0, 'open' => 100, 'short' => 0], OnlineMath::split(100, 0, OnlineMath::OFF, 30));
        $this->assertSame(10, OnlineMath::split(10, 20, OnlineMath::OFF)['short']);
    }

    public function test_the_given_quantity_never_passes_what_is_left(): void
    {
        $this->assertSame(20, OnlineMath::givenAfter(40, 20, 30));
        $this->assertSame(30, OnlineMath::givenAfter(100, 20, 30));
        $this->assertSame(0, OnlineMath::givenAfter(5, 20, 30));
    }

    public function test_the_newest_order_is_short_first(): void
    {
        $this->assertSame(['old' => 0, 'new' => 5], OnlineMath::spreadShort(['old' => 10, 'new' => 10], 15));
        $this->assertSame(['old' => 10, 'new' => 10], OnlineMath::spreadShort(['old' => 10, 'new' => 10], -3));
    }

    /** 100 on hand, 20 reserved, 30 given: 50 is open. */
    #[DataProvider('takes')]
    public function test_what_the_shop_may_take(string $rule, int $qty, ?string $why): void
    {
        $this->assertSame($why, OnlineMath::blocks($qty, 100, 20, 30, $rule));
    }

    public static function takes(): array
    {
        return [
            'open only, fits' => ['refuse', 50, null],
            'open only, one too many' => ['refuse', 51, 'given'],
            'also the given' => ['free', 80, null],
            'never the reserved' => ['free', 81, 'reserved'],
            'everything' => ['allow', 100, null],
        ];
    }
}
