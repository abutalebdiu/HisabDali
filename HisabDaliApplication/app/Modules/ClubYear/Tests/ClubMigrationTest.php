<?php

namespace App\Modules\ClubYear\Tests;

use App\Modules\ClubPeople\Tests\ClubSetup;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M51.04 The columns of purpose funds go and come back with rows in place. Added by hand (batch 32). */
class ClubMigrationTest extends TestCase
{
    use ClubSetup;
    use RefreshDatabase;

    public function test_down_and_up_with_a_purpose_fund_in_place(): void
    {
        $this->setUpClub();
        $fund = FundBook::add($this->club, ['name' => 'শীতবস্ত্র', 'kind' => Fund::PURPOSE, 'what_for' => 'কম্বল'], $this->clubUserId);
        $migration = require base_path('app/Modules/Funds/Database/Migrations/2027_01_06_101000_funds_for_a_purpose.php');
        $migration->down();
        $this->assertSame(['other', false], [DB::table('funds')->where('id', $fund->getKey())->value('kind'), Schema::hasColumn('club_grants', 'fund_id')]);
        $migration->up();
        $this->assertSame([true, true], [Schema::hasColumn('funds', 'what_for'), Schema::hasColumn('club_grants', 'fund_id')]);
    }
}
