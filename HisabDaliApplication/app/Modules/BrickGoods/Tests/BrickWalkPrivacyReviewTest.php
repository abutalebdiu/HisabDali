<?php

namespace App\Modules\BrickGoods\Tests;

use App\Models\Role;
use App\Modules\BrickSeasons\Tests\KilnSetup;
use App\Modules\Home\Tests\WalksPages;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M72.04 Every page of the panel of a kiln, opened by somebody who may do everything but see what the bricks cost. Everything is invented. Privacy review of batch 43. */
class BrickWalkPrivacyReviewTest extends TestCase
{
    use BrickYard;
    use RefreshDatabase;
    use WalksPages;

    public function test_who_may_not_see_costs_does_not_read_what_sorted_bricks_are_worth(): void
    {
        $this->yard(43216);
        // 5,402 for a thousand: 5,000 good ones are worth 27,010.
        $this->sorted(['one' => 5000, 'broken' => 500]);
        $worth = $this->sums(27010);
        $all = fn (string $table) => DB::table($table)->where('business_id', $this->business->getKey())->pluck('id')->map(strval(...))->all();
        $ids = ['brickGood' => $all('brick_goods'), 'sorting' => $all('brick_sortings'), 'brickSeason' => $all('brick_seasons'), 'voucher' => $all('vouchers'), 'item' => $all('items'), 'entry' => $all('ledger_entries'), 'journalEntry' => $all('ledger_entries')];
        // The owner reads it, so the walk looks at the right pages.
        $this->assertStringContainsString($worth[1], (string) $this->get(route('panel.brick_goods.sortings'))->getContent());

        $this->signInStaff($this->business, 'manager');
        Role::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', 'manager')->firstOrFail()->syncPermissions(array_values(array_diff(Permissions::assignable(), ['commerce.brick.cost.view'])));
        $this->freshAccess();
        $pages = $this->walk($ids);
        // The books and the common stock pages keep their sums, under the keys of the stock and the ledger; what is said of bricks does not.
        $this->assertSame([], $this->leaks(array_filter($pages, fn (string $at) => preg_match('#^panel(/(brick_|vouchers|audit-log|parties|dues|expenses).*)?$#', $at) === 1, ARRAY_FILTER_USE_KEY), ['worth' => $worth, 'thousand' => $this->sums(5402)]));
    }
}
