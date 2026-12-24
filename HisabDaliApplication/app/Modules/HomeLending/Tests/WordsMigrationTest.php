<?php

namespace App\Modules\HomeLending\Tests;

use App\Modules\Home\Tests\HomeSetup;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M52.04 Words of loans that a home wrote before batch 32 are hidden by the migration and come back when it is taken back. Added by hand (batch 32). */
class WordsMigrationTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    public function test_down_shows_the_words_and_up_hides_them_with_their_copies(): void
    {
        $this->setUpHome();
        $loan = Loans::create($this->home, ['loan_kind' => 'borrowing', 'party_id' => $this->homeParty()->id, 'name' => 'হৃদরোগের ঋণ', 'started_on' => '2026-12-01', 'amount_paisa' => 100_00, 'account_id' => $this->homeAccount('1010'), 'notes' => 'গোপন কথা', 'due_on' => '2026-12-27',
            'plan' => ['freq' => 'once', 'first_due_on' => '2026-12-27', 'instalment_paisa' => 100_00]], $this->homeUserId);
        $migration = require base_path('app/Modules/HomeLending/Database/Migrations/2027_01_06_103100_hide_the_words_of_loans_at_home.php');
        $migration->down();
        $this->assertSame('হৃদরোগের ঋণ', DB::table('loans')->value('name'));
        // As it stood before the batch: copies in the operation and the schedule.
        DB::table('operations')->where('id', $loan->operation_id)->update(['title' => 'হৃদরোগের ঋণ', 'attributes' => json_encode(['interest_terms' => 'গোপন কথা'])]);
        DB::table('schedules')->where('operation_id', $loan->operation_id)->update(['title' => 'হৃদরোগের ঋণ', 'amount_paisa' => 100_00]);
        $migration->up();

        foreach (['loans', 'operations', 'schedules'] as $table) {
            $all = json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('হৃদরোগ', $all, $table);
            $this->assertStringNotContainsString('গোপন', $all, $table);
        }
        $this->assertSame(['হৃদরোগের ঋণ', 'গোপন কথা'], [Loan::query()->sole()->name, Loan::query()->sole()->notes]);
        $this->assertSame('{}', DB::table('operations')->where('id', $loan->operation_id)->value('attributes'));
        $this->assertNull(DB::table('schedules')->where('operation_id', $loan->operation_id)->value('amount_paisa'));
    }
}
