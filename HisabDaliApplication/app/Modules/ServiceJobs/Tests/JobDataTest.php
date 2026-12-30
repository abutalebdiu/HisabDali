<?php

namespace App\Modules\ServiceJobs\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceJobs\Support\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.06, M81.07 What is kept of a job, for whom; the account of the buyer is deleted; the tables with rows in place. Added by hand (batch 23). */
class JobDataTest extends TestCase
{
    use JobTestSetup, RefreshDatabase;

    private function asked(ServiceBooking $b, bool $yes): ServiceQuote
    {
        $quote = Quotes::send((string) $this->cool->business_id, $b->number, $this->cool->business->owner, [['kind' => 'part', 'name' => 'ক্যাপাসিটর', 'qty' => '2', 'unit_paisa' => 35000]], 'আসল জিনিস', (string) Str::uuid());

        return $yes ? Quotes::approve($this->buyer, $b->number, (string) $quote->getKey()) : Quotes::refuse($this->buyer, $b->number, (string) $quote->getKey(), 'করিম ভাই বলেছেন দাম কম');
    }

    public function test_the_copies_hold_the_prices_and_no_code(): void
    {
        $b = $this->job('started');
        $this->asked($b, false);
        $code = $this->code($b, JobCode::FINISH);
        $mine = collect(ExportSets::personal($this->buyer))->keyBy('key')['service_quotes'];
        $row = (array) $mine['query']->sole();
        $this->assertSame([$b->number, 'ক্যাপাসিটর', 70000, 'করিম ভাই বলেছেন দাম কম'], [$row['number'], $row['name'], $row['amount_paisa'], $row['answer_note']]);
        $this->assertSame([], array_diff($mine['columns'], array_keys($row)));
        $sets = ExportSets::business($this->cool->business)['sets'];
        $theirs = collect($sets)->firstWhere('key', 'service_quotes');
        $row = (array) $theirs['query']->sole();
        $this->assertSame([], array_diff($theirs['columns'], array_keys($row)));
        $this->assertArrayNotHasKey('answer_note', $row);
        $this->assertStringNotContainsString('করিম', json_encode($row, JSON_UNESCAPED_UNICODE));
        $this->assertEmpty(array_filter(array_column($sets, 'table'), fn ($t) => $t === 'service_job_codes'));
        $this->assertMatchesRegularExpression('/^\d{4}$/', $code);
        $this->assertArrayNotHasKey('code', JobCode::query()->where('kind', 'finish')->sole()->toArray());
        $this->assertSame(0, collect(ExportSets::business($this->cold->business)['sets'])->firstWhere('key', 'service_quotes')['query']->count());
    }

    public function test_the_buyer_deletes_the_account_while_the_work_goes_on(): void
    {
        $b = $this->job('started');
        $this->asked($b, false);
        $ahead = $this->booking(['day' => '2026-12-30']);
        Bookings::confirm((string) $this->cool->business_id, $ahead->number, $this->cool->business->owner);
        $request = AccountDeletion::request($this->buyer, 'web', null);
        $request->forceFill(['effective_at' => now()->subMinute()])->save();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        // What is ahead is cancelled; what was begun the provider can still finish, with a reason in place of the code.
        $this->assertSame([ServiceBooking::STARTED, ServiceBooking::CANCELLED, null], [$b->refresh()->state, $ahead->refresh()->state, ServiceQuote::query()->sole()->answer_note]);
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertDontSee('করিম');
        Jobs::finish((string) $this->cool->business_id, $b->number, $this->cool->business->owner, ['why' => 'no_code']);
        $this->assertSame(ServiceBooking::DONE, $b->refresh()->state);
    }

    public function test_the_tables_go_and_come_back_with_jobs_in_every_state(): void
    {
        $this->cool->forceFill(['at_once' => 2])->save();
        $done = $this->job('done');
        $this->at('2026-12-27 08:00');
        $begun = $this->job('started');
        $this->asked($begun, true);
        $newer = collect([...glob(base_path('app/Modules/*/Database/Migrations/2026_12_28_1*.php')), /* batch 48: yearly contracts, members, offices (M81.16) */ ...glob(base_path('app/Modules/Service*/Database/Migrations/2027_01_22_1*.php'))])->sortBy(fn (string $f) => basename($f))->map(fn (string $f) => require $f)->values();
        $newer->reverse()->each(fn ($m) => $m->down());
        $this->assertSame(['confirmed', 'confirmed'], DB::table('service_bookings')->orderBy('number')->pluck('state')->all());
        $this->assertSame(['confirmed', 'confirmed'], DB::table('service_booking_asks')->pluck('result')->all());
        $newer->each(fn ($m) => $m->up());
        $this->assertSame([BookingAsk::CONFIRMED, 0, 2], [$done->asks()->sole()->result, ServiceQuote::query()->count(), ServiceBooking::query()->count()]);
        // And the old ones run on by the rules of now: nothing closes before a reminder.
        $this->at('2027-01-10 10:00');
        $this->assertSame([2, 0], [($run = Bookings::run())['reminded'], $run['expired']]);
    }
}
