<?php

namespace App\Modules\RegularDues\Tests;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleRules;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\RegularDues\Support\DuesException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** M41.03, M48.02, M49.02 Regular dues: days, money laid over them, changes. Added by hand (batch 30). */
class DuePlansTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-23 11:00', 'Asia/Dhaka')->utc());
        $this->seed(EntityTypeSeeder::class);
        ['business' => $this->business] = $this->signInOwner('mosque');
        $this->party = new Party(['name' => 'নমুনা দাতা']);
        $this->party->forceFill(['business_id' => $this->business->getKey()])->save();
    }

    private function start(int $taka, string $freq, string $from, array $more = []): Schedule
    {
        return DuePlans::start($this->business, DuePlans::SUBSCRIPTION, $this->party, $taka * 100, $freq, $from, null, $more);
    }

    private function state(int $paidTaka, string $today = '2026-12-23'): array
    {
        return DuePlans::state(DuePlans::of($this->business, DuePlans::SUBSCRIPTION), $paidTaka * 100, $today);
    }

    public function test_the_days_are_those_of_the_schedule_rules(): void
    {
        foreach ([['weekly', '2026-01-07'], ['monthly', '2025-01-31'], ['monthly', '2025-08-05'], ['yearly', '2024-02-29']] as [$freq, $from]) {
            $plan = $this->start(100, $freq, $from);
            $this->assertSame(ScheduleRules::dates((array) $plan->rule, $from, null, $from, '2029-03-31', null, 5000), DuePlans::daysOf($plan, '2029-03-31'), $freq.' '.$from);
            $plan->delete();
        }
    }

    public function test_money_pays_the_oldest_month_first(): void
    {
        $this->start(200, 'monthly', '2026-09-05');
        $state = $this->state(500);

        $this->assertSame([80000, 30000, 0], [$state['due'], $state['owed'], $state['ahead']]);
        $this->assertSame([['2026-11-05', 10000], ['2026-12-05', 20000]], array_map(fn ($r) => [$r['day'], $r['left']], $state['unpaid']));
        $this->assertSame('2026-10-05', $state['paid_until']);
        $this->assertSame(['day' => '2027-01-05', 'left' => 20000], $state['next']);
    }

    public function test_money_paid_ahead_reaches_into_the_months_to_come(): void
    {
        $this->start(200, 'monthly', '2026-12-05');
        $state = $this->state(700);

        $this->assertSame([0, 50000, '2027-02-05'], [$state['owed'], $state['ahead'], $state['paid_until']]);
        $this->assertSame(['day' => '2027-03-05', 'left' => 10000], $state['next']);
    }

    public function test_another_amount_counts_from_the_next_due_day(): void
    {
        $plan = $this->start(200, 'monthly', '2026-10-31', ['opening_paisa' => 50000]);
        $new = DuePlans::change($plan, 30000, '2026-11-10');

        $this->assertSame(['2026-11-30', '2026-11-29'], [$new->starts_on->toDateString(), $plan->refresh()->ends_on->toDateString()]);
        $days = DuePlans::days(DuePlans::of($this->business, DuePlans::SUBSCRIPTION), '2027-03-31');
        $this->assertSame([['2026-10-31', 50000], ['2026-10-31', 20000], ['2026-11-30', 30000], ['2026-12-31', 30000], ['2027-01-31', 30000], ['2027-02-28', 30000], ['2027-03-31', 30000]], array_map(fn ($r) => [$r['day'], $r['amount']], $days));
        $this->assertSame($new->getKey(), DuePlans::now(DuePlans::of($this->business, DuePlans::SUBSCRIPTION), '2026-12-23')->getKey());
    }

    public function test_a_change_from_the_first_day_puts_the_agreement_right(): void
    {
        $plan = $this->start(200, 'monthly', '2026-12-05', ['opening_paisa' => 10000]);
        $same = DuePlans::change($plan, 25000, '2026-12-01');

        $this->assertSame($plan->getKey(), $same->getKey());
        $this->assertSame(35000, $this->state(0)['owed']);
    }

    public function test_a_day_let_off_is_not_owed_and_can_be_asked_for_again(): void
    {
        $plan = $this->start(50, 'weekly', '2026-12-04');
        $plan = DuePlans::letOff($plan, '2026-12-11', 'ঈদের সপ্তাহ');
        $this->assertSame([10000, ['2026-12-04', '2026-12-18']], [$this->state(0)['owed'], array_column($this->state(0)['unpaid'], 'day')]);

        DuePlans::letOff($plan, '2026-12-11', null);
        $this->assertSame(15000, $this->state(0)['owed']);

        $this->expectException(DuesException::class);
        DuePlans::letOff($plan, '2026-12-12', 'ভুল দিন');
    }

    public function test_after_the_last_day_nothing_new_is_owed(): void
    {
        DuePlans::stop($this->start(100, 'monthly', '2026-08-01'), '2026-10-15');
        $state = $this->state(100);

        $this->assertSame([20000, null], [$state['owed'], $state['next']]);
        $again = $this->start(150, 'monthly', '2026-12-01');
        $this->assertSame(35000, $this->state(100)['owed']);
        $this->assertSame($again->getKey(), DuePlans::now(DuePlans::of($this->business, DuePlans::SUBSCRIPTION), '2026-12-23')->getKey());
    }

    public function test_one_agreement_at_a_time_but_two_series(): void
    {
        $this->start(100, 'monthly', '2026-12-01');
        $this->start(20, 'weekly', '2026-12-01', ['series' => 'other']);
        $this->assertCount(1, DuePlans::of($this->business, DuePlans::SUBSCRIPTION, null, 'other'));

        try {
            $this->start(100, 'weekly', '2026-12-10');
            $this->fail();
        } catch (DuesException $e) {
            $this->assertNotSame('', $e->getMessage());
        }
    }

    public function test_no_day_of_it_becomes_a_task(): void
    {
        $this->assertSame(0, ScheduleEngine::generate($this->start(100, 'monthly', '2026-12-25')));
        $this->assertSame([], collect(ScheduleEngine::dueItems((string) $this->business->getKey(), '2026-12-01', '2027-06-30'))->all());
    }

    /** Batch 31: begun on a wrong day, ended on the day before it began (the words of the savings page say so). */
    public function test_an_agreement_can_end_before_its_first_day(): void
    {
        $plan = $this->start(100, 'monthly', '2026-12-01');
        DuePlans::stop($plan, '2026-11-30');
        $this->start(100, 'monthly', '2026-12-05');
        $this->assertSame(10000, $this->state(0)['owed']);
    }

    /** Batch 31 (M50.02): the due of a flat belongs to the flat; single dues lie between the months. */
    public function test_dues_of_a_flat_and_single_dues(): void
    {
        $flat = AssetRegister::create('building', ['name' => 'A1'], [], $this->business);
        $charge = DuePlans::start($this->business, DuePlans::CHARGE, $flat, 200000, 'monthly', '2026-10-01');
        $this->assertSame([(string) $flat->getKey(), null], [(string) $charge->asset_id, $charge->party_id]);
        $lift = DuePlans::once($this->business, DuePlans::EXTRA, $flat, 50000, '2026-11-15', 'লিফট মেরামত');
        DuePlans::once($this->business, DuePlans::EXTRA, $flat, 10000, '2027-01-15', 'রং');
        $all = fn () => DuePlans::of($this->business, DuePlans::CHARGE, [(string) $flat->getKey()])->concat(DuePlans::of($this->business, DuePlans::EXTRA, [(string) $flat->getKey()]));

        $state = DuePlans::state($all(), 420000, '2026-12-23');
        $this->assertSame([650000, 230000, '2026-11-01'], [$state['due'], $state['owed'], $state['paid_until']]);
        $this->assertSame([['2026-11-15', 30000, 'লিফট মেরামত'], ['2026-12-01', 200000, null]], array_map(fn (array $u) => [$u['day'], $u['left'], $u['title']], $state['unpaid']));
        $this->assertSame(['day' => '2027-01-15', 'left' => 10000], DuePlans::state($all(), 850000, '2026-12-23')['next'], 'the month first, then the single due');

        $this->assertTrue(DuePlans::isOnce($lift));
        DuePlans::cancel($lift);
        $this->assertSame(180000, DuePlans::state($all(), 420000, '2026-12-23')['owed']);
        $this->assertSame([], collect(ScheduleEngine::dueItems((string) $this->business->getKey(), '2026-10-01', '2027-06-30'))->all());
    }
}
