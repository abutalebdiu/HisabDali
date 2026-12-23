<?php

namespace App\Modules\PressRates\Tests;

use App\Modules\PressRates\Support\PressMath;
use PHPUnit\Framework\TestCase;

/** M46.02 The sums of a press, each one worked by hand first. Added by hand (batch 28). */
class PressMathTest extends TestCase
{
    public function test_lengths_become_thousandths_of_an_inch(): void
    {
        $this->assertSame([8500, 125, 0], [PressMath::mil('8.5'), PressMath::mil('0.125'), PressMath::mil(null)]);
        // 21 cm / 2.54 = 8.2677; 297 mm / 25.4 = 11.6929; 25.4 mm is one inch.
        $this->assertSame([8268, 11693, 1000], [PressMath::mil('21', 'cm'), PressMath::mil('297', 'mm'), PressMath::mil('25.4', 'mm')]);
    }

    public function test_pieces_on_a_sheet_both_ways_with_the_gap(): void
    {
        // 23 x 36 cut in 8: pieces of 9 x 11.5 fill it when there is no gap: 11.5 twice in 23, 9 four times in 36.
        $this->assertSame(['n' => 8, 'across' => 2, 'down' => 4, 'turned' => true], PressMath::ups(23000, 36000, 9000, 11500));
        // With 1/8 inch between them they do not: 23.125 / 11.625 = 1, and 9 wide: 23.125 / 9.125 = 2, 36.125 / 11.625 = 3.
        $this->assertSame(['n' => 6, 'across' => 2, 'down' => 3, 'turned' => false], PressMath::ups(23000, 36000, 9000, 11500, 125));
        // A trimmed leaf of 8.5 x 11 does: 36.125 / 8.625 = 4, 23.125 / 11.125 = 2.
        $this->assertSame(8, PressMath::ups(23000, 36000, 8500, 11000, 125)['n']);
        // Visiting cards 3.5 x 2 on 22 x 28: 3.5 along 22 (22.125 / 3.625 = 6), 2 along 28 (28.125 / 2.125 = 13) = 78; turned 10 x 7 = 70.
        $this->assertSame(['n' => 78, 'across' => 6, 'down' => 13, 'turned' => false], PressMath::ups(22000, 28000, 3500, 2000, 125));
        // As large as the sheet: once. Larger: not at all.
        $this->assertSame([1, 0], [PressMath::ups(23000, 36000, 36000, 23000, 125)['n'], PressMath::ups(23000, 36000, 24000, 24000)['n']]);
    }

    public function test_a_whole_sheet_is_cut_for_the_machine(): void
    {
        // The machine takes 18 x 23: 23 x 36 in two halves of 23 x 18, four leaves on each.
        $this->assertSame(['cuts' => 2, 'by' => [1, 2], 'w' => 23000, 'h' => 18000, 'ups' => 4, 'across' => 2, 'down' => 2, 'turned' => true], PressMath::layout(23000, 36000, 8500, 11000, 125, 18000, 23000));
        // The large machine takes it whole: eight at once, no cut.
        $layout = PressMath::layout(23000, 36000, 8500, 11000, 125, 23000, 36000);
        $this->assertSame([1, 8], [$layout['cuts'], $layout['ups']]);
        // Too large for the machine, or the machine takes no sheet as small as this.
        $this->assertNull(PressMath::layout(23000, 36000, 20000, 30000, 0, 18000, 23000));
        $this->assertNull(PressMath::layout(10000, 10000, 5000, 5000, 0, 23000, 36000, 12000, 15000));
        $this->assertTrue(PressMath::goesIn(23000, 18000, 18000, 23000, 10000, 12000));
        $this->assertFalse(PressMath::goesIn(9000, 12000, 18000, 23000, 10000, 12000));
    }

    public function test_sheets_plates_and_impressions(): void
    {
        // 1,000 leaflets, four at once: 250 sheets, 50 to set up, 4% of 250 = 10.
        $this->assertSame(['net' => 250, 'waste' => 60, 'all' => 310], PressMath::sheets(1000, 4, 1, 50, 400));
        // 1,001 need one sheet more, and 4% of 251 = 10.04 is eleven whole sheets.
        $this->assertSame(['net' => 251, 'waste' => 61, 'all' => 312], PressMath::sheets(1001, 4, 1, 50, 400));
        // A book of 96 pages has 48 leaves; 16 at once make three sets of plates; 95 pages need as many leaves.
        $this->assertSame([48, 48, 3], [PressMath::leaves(96), PressMath::leaves(95), PressMath::forms(48, 16)]);
        // Eight leaves on a sheet for sixteen: one set.
        $this->assertSame(1, PressMath::forms(8, 16));
        // 4+4 on two colours in a pass: twice for each side; 1+0 once; 4+1 on one colour: five times.
        $this->assertSame([4, 1, 5], [PressMath::passes(4, 4, 2), PressMath::passes(1, 0, 2), PressMath::passes(4, 1, 1)]);
    }

    public function test_money(): void
    {
        // 155 sheets of a ream at ৳2,000 = 155 x 4 = ৳620; 1,240 impressions at ৳300 = ৳372.
        $this->assertSame([62000, 37200], [PressMath::cost(155, 200000, 500), PressMath::cost(1240, 30000, 1000)]);
        // Half a paisa goes up, less goes down.
        $this->assertSame([1, 0], [PressMath::cost(1, 1, 2), PressMath::cost(1, 1, 3)]);
        // ৳100 and 25% = ৳125; ৳100.10 and 25% = ৳125.125, up to the whole taka ৳126, to ৳10 ৳130.
        $this->assertSame([12500, 12600, 13000, 12513], [PressMath::price(10000, 2500, 100), PressMath::price(10010, 2500, 100), PressMath::price(10010, 2500, 1000), PressMath::price(10010, 2500, 1)]);
    }
}
