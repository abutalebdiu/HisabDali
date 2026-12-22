<?php

namespace App\Modules\AiCredits\Tests;

use App\Modules\AiCredits\Database\Seeders\AiCreditPackSeeder;
use App\Modules\AiCredits\Support\AiCreditUse;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/** M32.07 Sums that need no database. Written by hand. */
class AiCreditPureTest extends TestCase
{
    public function test_drafts_and_credits_fall_on_their_dhaka_day(): void
    {
        $utc = new DateTimeZone('UTC');
        $today = new DateTimeImmutable('2026-12-22 00:00', new DateTimeZone('Asia/Dhaka'));

        $days = AiCreditUse::fill($today, 3, [
            new DateTimeImmutable('2026-12-21 18:30', $utc), // 00:30 on the 22nd in Dhaka
            new DateTimeImmutable('2026-12-21 17:59', $utc), // still the 21st
            new DateTimeImmutable('2026-12-10 10:00', $utc), // too old
        ], [
            [new DateTimeImmutable('2026-12-21 18:30', $utc), 2],
            [new DateTimeImmutable('2026-12-21 10:00', $utc), 1],
            [new DateTimeImmutable('2026-12-21 11:00', $utc), -1],
            [new DateTimeImmutable('2026-12-20 10:00', $utc), -3],
        ]);

        $this->assertSame(['2026-12-22', '2026-12-21', '2026-12-20'], array_column($days, 'day'));
        $this->assertSame([1, 1, 0], array_column($days, 'drafts'));
        $this->assertSame([2, 0, 0], array_column($days, 'credits'));
        $this->assertSame(['drafts' => 2, 'credits' => 2], AiCreditUse::sum($days, 0, 2));
        $this->assertSame(['drafts' => 0, 'credits' => 0], AiCreditUse::sum($days, 5, 7));
    }

    public function test_a_bigger_starting_pack_never_costs_more_per_credit(): void
    {
        $last = PHP_INT_MAX;

        foreach (AiCreditPackSeeder::PACKS as [$credits, $bonus, , , $paisa]) {
            $each = $paisa / ($credits + $bonus);
            $this->assertLessThan($last, $each);
            $last = $each;
        }
    }
}
