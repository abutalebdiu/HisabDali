<?php

namespace App\Modules\BookWarnings\Tests;

use App\Models\Business;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Support\Looks;
use App\Modules\BookWarnings\Support\Warnings;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\BookWarnings\Support\WarningText;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Tests\DailyTestSetup;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Reports\Support\ModuleSwitch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M36.06 Drivers whose deposit stays short and vehicles that bring less than their kind. Added by hand (batch 24). */
class DepositWarningsTest extends TestCase
{
    use DailyTestSetup;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** One day of one driver: opened in the morning, money in the evening (null: none). */
    private function lived(Business $business, Driver $driver, string $day, ?int $taka, ?string $stood = null): DailyDay
    {
        $this->clockAt($day.' 08:00');
        DayBook::open($business->fresh(), $day);
        $row = $this->row($business, $day, $driver);
        $stood === null || DayBook::stood($business->fresh(), $row, $stood, null, (string) $business->owner_id);
        $taka === null || Deposits::many($business->fresh(), $day, [(string) $row->getKey() => ['amount' => $taka * 100, 'account_id' => $this->cash($business), 'key' => (string) Str::uuid(), 'seen' => null]], (string) $business->owner_id);

        return $row->fresh();
    }

    private function cash(Business $business): string
    {
        return (string) Deposits::accounts((string) $business->getKey())->first()->getKey();
    }

    private function look(Business $business): int
    {
        return Looks::at($business->fresh());
    }

    private function open(Business $business, string $kind): ?BookWarning
    {
        return BookWarning::withoutGlobalScope('business')->where('book_warnings.business_id', $business->getKey())->where('kind', $kind)->open()->first();
    }

    private function days(string $from, int $count): array
    {
        return array_map(fn (int $i) => CarbonImmutable::parse($from)->addDays($i)->toDateString(), range(0, $count - 1));
    }

    public function test_a_deposit_that_stays_short_is_told_and_goes_when_it_is_paid(): void
    {
        [, $business, $driver] = $this->ready();

        foreach ($this->days('2026-12-23', 5) as $i => $day) {
            $this->lived($business, $driver, $day, [700, 500, 400, null, 700][$i]);
        }

        // The morning after: the last day may still be written, so it is left out.
        $this->clockAt('2026-12-28 09:00');
        $this->assertSame(1, $this->look($business));
        $w = $this->open($business, 'deposit_short');
        $this->assertSame([(string) $driver->party_id, 120000, '2026-12-26'], [$w->party_id, $w->amount_paisa, $w->day->toDateString()]);
        $this->assertSame([4, 3, 210000, 90000], [$w->fact('days'), $w->fact('short'), $w->fact('asked'), $w->fact('paid')]);
        WarningText::load(collect([$w]));
        $text = WarningText::sentence($w, $business);
        $this->assertSame('রহিম: গত ৭ দিনের মধ্যে জমার দিন ছিল ৪, তার ৩ দিনে জমা কম। ওই দিনগুলোয় দেওয়ার কথা ছিল ৳২,১০০.০০, এসেছে ৳৯০০.০০, এখনো কম ৳১,২০০.০০। চালকের সাথে মিলিয়ে দেখুন।', $text);
        $this->assertStringNotContainsString('চুরি', $text);
        $this->assertSame(route('panel.daily_deposits.driver', $driver), WarningText::links($w)[0]['url']);

        // He brings the old money: nothing is owed for those days any more.
        $this->clockAt('2026-12-28 18:00');
        Deposits::old($business->fresh(), $driver->party, '2026-12-28', 120000, $this->cash($business), (string) Str::uuid(), (string) $business->owner_id);
        $this->assertSame(0, $this->look($business));
        $this->assertNull($this->open($business, 'deposit_short'));
        $this->assertNotNull($w->fresh()->gone_at);
    }

    public function test_days_that_stood_and_an_old_debt_alone_are_not_short(): void
    {
        [, $business, $driver] = $this->ready();
        $this->rules($business, ['late_ask' => 0]);
        // Three days short long ago, then every day in full: the books call the newest days owed, but money came in on them.
        foreach ($this->days('2026-12-23', 3) as $day) {
            $this->lived($business, $driver, $day, null);
        }
        foreach ($this->days('2026-12-26', 8) as $i => $day) {
            $this->lived($business, $driver, $day, in_array($i, [2, 3, 4], true) ? null : 700, in_array($i, [2, 3, 4], true) ? 'repair' : null);
        }

        $this->clockAt('2027-01-03 14:00');
        $this->assertSame(0, $this->look($business));
        $this->assertNull($this->open($business, 'deposit_short'));
    }

    public function test_right_as_it_is_holds_for_two_weeks_while_it_goes_on(): void
    {
        [$user, $business, $driver] = $this->ready();
        foreach ($this->days('2026-12-23', 4) as $day) {
            $this->lived($business, $driver, $day, 300);
        }
        $this->clockAt('2026-12-26 20:00');
        $this->assertSame(1, $this->look($business));
        Warnings::settle($this->open($business, 'deposit_short'), BookWarning::OK, null, false, (string) $user->getKey());

        foreach ($this->days('2026-12-27', 3) as $day) {
            $this->lived($business, $driver, $day, 300);
        }
        $this->clockAt('2026-12-29 20:00');
        $this->assertSame(0, $this->look($business));
        $this->assertNull($this->open($business, 'deposit_short'));

        foreach ($this->days('2026-12-30', 13) as $day) {
            $this->lived($business, $driver, $day, 300);
        }
        $this->clockAt('2027-01-11 20:00');
        $this->assertSame(1, $this->look($business));
        $this->assertSame(BookWarning::FRESH, $this->open($business, 'deposit_short')->state);
    }

    public function test_who_brings_what_there_is_is_held_against_the_own_usual_day(): void
    {
        $this->clockAt('2026-12-01 09:00');
        [, $business] = $this->owner();
        $driver = $this->driver($business);
        $duty = $this->duty($business, $this->vehicle($business), $driver);
        $this->target($business, $duty, null, '2026-12-01', ['mode' => 'variable']);

        foreach ($this->days('2026-12-01', 19) as $i => $day) {
            $this->lived($business, $driver, $day, $i < 12 ? 800 + $i : ($i % 2 === 0 ? 400 : 850));
        }
        $this->clockAt('2026-12-19 20:00');
        $this->assertSame(1, $this->look($business));
        $w = $this->open($business, 'deposit_short');
        $this->assertTrue($w->fact('own'));
        // The week of the 12th to the 18th: the 13th, 15th and 17th.
        $this->assertSame([7, 3], [$w->fact('days'), $w->fact('short')]);
        WarningText::load(collect([$w]));
        $this->assertStringContainsString('সাধারণত দিনে ৳৮০৫.০০-এর মতো আসে', WarningText::sentence($w, $business));
    }

    public function test_a_vehicle_that_brings_less_than_others_of_its_kind(): void
    {
        $this->clockAt('2026-12-01 09:00');
        [, $business] = $this->owner();
        $drivers = [];

        foreach ([['ঢাকা থ ১১-০০০১', 'cng', 800], ['ঢাকা থ ১১-০০০২', 'cng', 900], ['ঢাকা থ ১১-০০০৩', 'cng', 400], ['ঢাকা ট ১১-০০০৪', 'truck', 100]] as $i => [$reg, $kind, $taka]) {
            $drivers[$i] = $this->driver($business, 'চালক '.$i);
            $this->target($business, $this->duty($business, $this->vehicle($business, $reg, $kind), $drivers[$i]), $taka, '2026-12-01');
        }

        foreach ($this->days('2026-12-01', 12) as $day) {
            foreach ([800, 900, 400, 100] as $i => $taka) {
                $this->lived($business, $drivers[$i], $day, $taka);
            }
        }

        $this->clockAt('2026-12-12 20:00');
        $this->assertSame(1, $this->look($business));
        $w = $this->open($business, 'vehicle_low');
        // Eleven days are over; the only truck has nothing to be held against.
        $this->assertSame([40000, 80000, 11, 2, 440000], [$w->fact('average'), $w->fact('usual'), $w->fact('ran'), $w->fact('others'), $w->amount_paisa]);
        WarningText::load(collect([$w]));
        $this->assertStringContainsString('গত ৩০ দিনে ১১ দিন চলেছে, দিনে গড়ে এসেছে ৳৪০০.০০', WarningText::sentence($w, $business));
        $this->assertNull($this->open($business, 'deposit_short'));
    }

    public function test_without_the_module_nothing_of_it_is_looked_at_or_shown(): void
    {
        [, $business, $driver] = $this->ready();
        foreach ($this->days('2026-12-23', 4) as $day) {
            $this->lived($business, $driver, $day, 100);
        }
        $this->clockAt('2026-12-26 20:00');
        $this->look($business);
        $this->get(route('panel.book_warnings.index'))->assertOk()->assertSee('কয়েক দিন ধরে জমা কম');

        DB::table('business_modules')->where('business_id', $business->getKey())->where('module', 'M38')->update(['enabled' => false]);
        $this->freshAccess();
        ModuleSwitch::flush();
        $this->assertNotContains('deposit', WarningSettings::possible($business->fresh()));
        $this->get(route('panel.book_warnings.index'))->assertOk()->assertDontSee('কয়েক দিন ধরে জমা কম');
        $this->get(route('panel.book_warnings.settings'))->assertOk()->assertDontSee('name="deposit"', false);
    }
}
