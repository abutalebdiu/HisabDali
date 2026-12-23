<?php

namespace App\Modules\ServiceChanges\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Tests\BookingTestSetup;
use App\Modules\ServiceChanges\Models\ServiceMove;
use App\Modules\ServiceChanges\Support\Moves;
use App\Modules\ServiceProviders\Support\Availability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.08 The rows of changed times: for whom they are, what stays after an account is deleted, few questions to the database, and the table with rows in place. Added by hand (batch 23). */
class MoveDataTest extends TestCase
{
    use BookingTestSetup, RefreshDatabase;

    private function waiting(): ServiceBooking
    {
        $b = $this->booking();
        Moves::ask($this->buyer, $b->number, '2026-12-29', '11-13');
        Bookings::confirm((string) $this->cool->business_id, $b->number, $this->cool->business->owner);
        Moves::ask($this->buyer, $b->number, '2026-12-30', '14-16');

        return $b->refresh();
    }

    public function test_the_copies_of_the_data_hold_the_own_part_only(): void
    {
        $b = $this->waiting();
        $this->assertSame(2, collect(ExportSets::personal($this->buyer))->keyBy('key')['service_moves']['query']->count());
        $this->assertSame(0, collect(ExportSets::personal($this->cool->business->owner))->keyBy('key')['service_moves']['query']->count());
        $set = collect(ExportSets::business($this->cool->business)['sets'])->firstWhere('key', 'service_moves');
        $row = (array) $set['query']->first();
        $this->assertSame($b->number, $row['number']);
        $this->assertSame([], array_diff($set['columns'], array_keys($row)));
        $this->assertSame(0, collect(ExportSets::business($this->cold->business)['sets'])->firstWhere('key', 'service_moves')['query']->count());
    }

    public function test_a_question_goes_with_the_account(): void
    {
        $b = $this->waiting();
        $request = AccountDeletion::request($this->buyer, 'web', null);
        $request->forceFill(['effective_at' => now()->subMinute()])->save();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame(ServiceBooking::CANCELLED, $b->refresh()->state);
        $this->assertTrue(Availability::isFree($this->cool, '2026-12-30', '14-16'));
        Moves::run();
        $this->assertSame(0, ServiceMove::query()->where('state', ServiceMove::WAITING)->count());
    }

    public function test_many_providers_are_looked_at_with_the_same_few_questions(): void
    {
        $this->waiting();
        $count = function (array $providers): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            Availability::nextOf($providers);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->assertSame($count([$this->cool]), $count([$this->cool, $this->cold]));
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->assertNotEmpty(Availability::freeDays($this->cool));
        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()));
    }

    public function test_the_table_goes_and_comes_back_with_rows_in_place(): void
    {
        $this->waiting();
        $migration = require app_path('Modules/ServiceChanges/Database/Migrations/2026_12_28_103000_create_service_moves_table.php');
        $migration->down();
        $migration->up();
        $this->assertSame(0, ServiceMove::query()->count());
        $this->booking(['day' => '2026-12-31'], $this->cold->business->owner);
        Moves::ask($this->buyer, ServiceBooking::query()->where('user_id', $this->buyer->getKey())->value('number'), '2026-12-30', '16-18');
        $this->assertSame(1, ServiceMove::query()->count());
        Artisan::call('schedule:list');
        $this->assertStringContainsString('service-moves', Artisan::output());
    }
}
