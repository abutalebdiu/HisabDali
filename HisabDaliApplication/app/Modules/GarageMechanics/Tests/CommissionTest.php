<?php

namespace App\Modules\GarageMechanics\Tests;

use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageMechanics\Models\GarageCommission;
use App\Modules\GarageMechanics\Support\Commission;
use App\Modules\GarageMechanics\Support\Hands;
use App\Modules\GarageMechanics\Support\Mechanics;
use App\Modules\GarageMechanics\Support\Rules;
use App\Modules\Home\Tests\Ids;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Reckon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M84.04 What a bill gives the mechanics: percent and fixed sums, shares, discount, rules from a day on, bills taken back, and what of it stands in the books. Added by hand (batch 47). */
class CommissionTest extends TestCase
{
    use MechanicSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    public function test_sixty_forty_of_an_odd_sum_after_discount_adds_up_and_without_hr_nothing_goes_into_the_books(): void
    {
        [$karim, $jamal] = [$this->mechanic('করিম'), $this->mechanic('জামাল')];
        $this->percent('12.5');
        [$job, $line] = $this->doneBy([[$karim, 60], [$jamal, 40]], 333);
        $bill = $this->bill($job, ['lines' => [(string) $line->getKey() => ['discount_type' => 'amount', 'discount_value' => '10.35']]]);

        // 333.00 - 10.35 = 322.65; 12.5 percent = 40.33125 = 40.33; sixty of a hundred = 24.20 and the rest.
        $this->assertSame(32265, (int) $bill->lines()->where('kind', 'labour')->value('net_paisa'));
        $this->assertSame(['করিম' => 2420, 'জামাল' => 1613], $this->commission($job));
        $this->assertSame([19359, 12906], GarageCommission::query()->orderBy('share_from')->pluck('base_paisa')->all());
        $this->assertSame([], $this->entries());

        $sums = $this->byName();
        $this->assertSame([1, 1, 19359, 2420, 0, 2420, 0], array_values(array_diff_key($sums['করিম'], array_flip(['mechanic_id', 'name', 'contract']))));
        $this->assertSame(['commission_paisa' => 4033, 'waiting' => 0, 'mechanics' => ['করিম', 'জামাল']], Commission::byJob($this->garage, [(string) $job->getKey()])[(string) $job->getKey()]);
        $this->assertSame(4033, array_sum(array_column($sums, 'commission_paisa')));
    }

    public function test_parts_give_nothing_and_the_mechanic_of_the_job_counts_where_a_line_names_nobody(): void
    {
        [$karim, $jamal] = [$this->mechanic('করিম'), $this->mechanic('জামাল')];
        $this->percent('10');
        $job = $this->job();
        $this->labour($job, 300);
        $second = $this->labour($job, 200, 'তার বদল');
        $this->part($job);
        Hands::lead($this->garage, (string) $job->getKey(), (string) $karim->getKey(), $this->by);
        Hands::put($second, [(string) $jamal->getKey() => 1], $this->by);
        $this->assertSame([true, false], collect(Hands::of($job->lines()->where('kind', 'labour')->orderBy('position')->pluck('id')->map(fn ($id) => (string) $id)->all()))->sortBy(fn ($h) => $h[0]['name'])->map(fn ($h) => $h[0]['lead'])->values()->all());
        $now = Hands::now($this->garage);
        $this->assertSame([1, 1], [$now[(string) $karim->getKey()][0]['works'], $now[(string) $jamal->getKey()][0]['works']]);
        $this->bill($this->ready($job));
        $this->assertSame(['করিম' => 3000, 'জামাল' => 2000], collect($this->commission($job))->sortKeys()->all());
    }

    public function test_a_fixed_sum_is_divided_and_free_work_counts_only_when_the_owner_says_so(): void
    {
        [$a, $b, $c] = [$this->mechanic('ক'), $this->mechanic('খ'), $this->mechanic('গ')];
        $this->fixed('100');
        [$job] = $this->doneBy([[$a, 1], [$b, 1], [$c, 1]]);
        $this->bill($job);
        $this->assertSame([3333, 3334, 3333], array_values($this->commission($job)));

        // The same work free under warranty: nothing; with the owner's tick the fixed sum.
        [$job, $line] = $this->doneBy([[$a, 1]]);
        $this->bill($job, ['lines' => [(string) $line->getKey() => ['free' => true]]]);
        $this->assertSame(['ক' => 0], $this->commission($job));

        $this->clock('2026-12-27 11:00');
        $this->fixed('100', true, '2026-12-27');
        [$job, $line] = $this->doneBy([[$a, 1]]);
        $this->bill($job, ['lines' => [(string) $line->getKey() => ['free' => true]]]);
        $this->assertSame(['ক' => 10000], $this->commission($job));

        $this->clock('2026-12-28 11:00');
        $this->percent('50', null, '2026-12-28');
        [$job, $line] = $this->doneBy([[$a, 1]]);
        $this->bill($job, ['lines' => [(string) $line->getKey() => ['free' => true]]]);
        $this->assertSame(['ক' => 0], $this->commission($job));
    }

    public function test_work_waits_for_a_rule_and_gets_its_worth_when_one_is_written_for_that_day(): void
    {
        $karim = $this->mechanic('ওস্তাদ করিম', 'contract');
        [$job] = $this->doneBy([[$karim, 1]]);
        $this->bill($job);
        $this->assertSame(['ওস্তাদ করিম' => null], $this->commission());
        $this->assertSame(1, $this->byName()['ওস্তাদ করিম']['waiting']);
        $this->assertSame([], $this->entries());

        // Only from tomorrow: it still waits.
        $this->percent('10', null, '2026-12-27');
        $this->assertSame(['ওস্তাদ করিম' => null], $this->commission());
        $this->percent('15');
        $this->assertSame(['ওস্তাদ করিম' => 4500], $this->commission());
        $this->assertSame(['ওস্তাদ করিম' => 4500], $this->entries());
    }

    public function test_a_rule_that_counted_stays_and_a_new_one_begins_on_a_later_day(): void
    {
        [$karim, $jamal] = [$this->mechanic('করিম'), $this->mechanic('জামাল')];
        $first = $this->percent('10');
        [$job] = $this->doneBy([[$karim, 1]]);
        $this->bill($job);
        $this->no('rule_used', fn () => Rules::remove($this->garage, $first));
        $this->no('counted', fn () => $this->percent('20', null, '2026-12-26'));
        $this->no('counted', fn () => $this->percent('20', $karim, '2026-12-26'));
        $this->no('rule_there', fn () => $this->percent('20'));
        $this->no('figure', fn () => $this->percent('100.01', null, '2027-01-01'));
        $this->no('figure', fn () => $this->percent('0', null, '2027-01-01'));

        // Jamal has no bill yet: his own rule may begin today; the one for all changes from tomorrow.
        $this->percent('50', $jamal, '2026-12-26');
        $second = $this->percent('20', null, '2026-12-27');
        [$other] = $this->doneBy([[$karim, 1], [$jamal, 1]]);
        $this->bill($other);
        $this->assertSame(['করিম' => 1500, 'জামাল' => 7500], $this->commission($other));
        $this->clock('2026-12-27 10:00');
        [$third] = $this->doneBy([[$karim, 1]]);
        $this->bill($third);
        $this->assertSame(['করিম' => 6000], $this->commission($third));
        $this->assertSame(['করিম' => 3000], $this->commission($job));

        // No commission from the New Year on, for him alone.
        Rules::add($this->garage, ['basis' => 'none', 'mechanic_id' => (string) $karim->getKey(), 'starts_on' => '2027-01-01'], $this->by);
        $this->clock('2027-01-01 10:00');
        [$fourth] = $this->doneBy([[$karim, 1]]);
        $this->bill($fourth);
        $this->assertSame(['করিম' => 0], $this->commission($fourth));
        $this->no('rule_used', fn () => Rules::remove($this->garage, $second));
    }

    public function test_a_contract_mechanic_is_owed_reckoned_and_paid_without_hr(): void
    {
        $ostad = $this->mechanic('ওস্তাদ সেলিম', 'contract');
        $this->assertDatabaseHas('party_roles', ['party_id' => $ostad->party_id, 'role_key' => 'supplier']);
        $this->assertDatabaseMissing('party_roles', ['role_key' => 'worker']);
        $this->percent('40');
        [$job] = $this->doneBy([[$ostad, 1]], 1000);
        $this->bill($job);
        $this->assertSame(['ওস্তাদ সেলিম' => 40000], $this->entries());
        $run = $this->reckon($ostad);
        $this->assertTrue((bool) $run->contract);
        $this->assertSame([40000, -40000], [$this->balance('5140', (string) $job->getKey()), $this->balance('2010')]);
        $this->assertSame(0, $this->balance('2020'));
        $this->assertSame(40000, $this->byName()['ওস্তাদ সেলিম']['reckoned_paisa']);
        $this->pay($ostad, 25000);
        $this->assertSame(15000, $this->owed($ostad));
    }

    public function test_a_bill_goes_back_before_the_reckoning_and_not_after_it(): void
    {
        $ostad = $this->mechanic('ওস্তাদ সেলিম', 'contract');
        $this->percent('40');
        [$job, $line] = $this->doneBy([[$ostad, 1]], 1000);
        $bill = $this->bill($job);
        $this->assertSame([], Commission::held($bill));
        JobMoney::undo($bill, 'ভুল বিল', $this->by);
        $this->assertSame([[], []], [$this->commission(), $this->entries()]);

        $again = $this->bill($job->refresh());
        $run = $this->reckon($ostad);
        $this->assertSame(['ওস্তাদ সেলিম'], Commission::held($again));
        $this->no('reckoned', fn () => Commission::mayGo($again));
        $this->no('reckoned', fn () => Commission::billGone($again));
        $this->no('reckoned', fn () => Hands::put($line, [], $this->by));

        try {
            JobMoney::undo($again, 'ভুল বিল', $this->by);
            $this->fail('A bill with a reckoned commission was taken back.');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('ওস্তাদ সেলিম', (string) Vouchers::message($e));
        }

        $this->assertSame(['ওস্তাদ সেলিম' => 40000], $this->commission());
        Reckon::undo($run, 'হিসাবটা আবার করতে হবে', $this->by);
        JobMoney::undo($again->refresh(), 'ভুল বিল', $this->by);
        $this->assertSame([[], [], 0], [$this->commission(), $this->entries(), $this->balance('5140')]);
    }

    public function test_who_did_it_can_be_put_right_after_the_bill(): void
    {
        [$karim, $ostad] = [$this->mechanic('করিম'), $this->mechanic('ওস্তাদ সেলিম', 'contract')];
        $this->percent('10');
        $job = $this->job();
        $line = $this->labour($job, 300);
        $this->bill($this->ready($job));
        $this->assertSame([], $this->commission());
        Hands::put($line, [(string) $ostad->getKey() => 1], $this->by);
        $this->assertSame([['ওস্তাদ সেলিম' => 3000], ['ওস্তাদ সেলিম' => 3000]], [$this->commission(), $this->entries()]);
        Hands::put($line, [(string) $karim->getKey() => 1, (string) $ostad->getKey() => 2], $this->by);
        $this->assertSame([['করিম' => 1000, 'ওস্তাদ সেলিম' => 2000], ['ওস্তাদ সেলিম' => 2000]], [$this->commission(), $this->entries()]);
        Hands::put($line, [], $this->by);
        $this->assertSame([[], []], [$this->commission(), $this->entries()]);
    }

    public function test_hr_switched_on_later_takes_what_was_counted_into_the_books_from_a_day_on(): void
    {
        $karim = $this->mechanic('করিম');
        $this->no('hr_off', fn () => $this->staff('রফিক'));
        $this->percent('10');
        [$job] = $this->doneBy([[$karim, 1]]);
        $this->bill($job);
        $this->clock('2026-12-27 10:00');
        [$job] = $this->doneBy([[$karim, 1]], 500);
        $this->bill($job);
        $this->no('not_bookable', fn () => Commission::toBooks($this->garage, $karim, '2026-12-01', $this->by));

        $this->withHr();
        $karim = Mechanics::save($this->garage, $karim, ['name' => 'করিম', 'kind' => 'staff', 'who' => 'new', 'is_active' => true], $this->by);
        $this->assertDatabaseHas('party_roles', ['party_id' => $karim->party_id, 'role_key' => 'worker']);
        $this->assertSame([], $this->entries());
        $this->assertSame(1, Commission::toBooks($this->garage, $karim, '2026-12-27', $this->by));
        $this->assertSame(0, Commission::toBooks($this->garage, $karim, '2026-12-27', $this->by));
        $this->assertSame(['করিম' => 5000], $this->entries());
        $this->assertSame([8000, 3000], [$this->byName()['করিম']['commission_paisa'], $this->byName()['করিম']['loose_paisa']]);
        $this->reckon($karim);
        $this->assertSame([5000, -5000, 0], [$this->balance('5140'), $this->balance('2020'), $this->balance('2010')]);
        $this->no('linked', fn () => Mechanics::save($this->garage, $karim, ['name' => 'করিম', 'kind' => 'contract', 'who' => null, 'is_active' => true], $this->by));

        // HR off again: bills still work, his commission is only counted.
        $this->withHr(false);
        [$job] = $this->doneBy([[$karim, 1]], 700);
        $this->bill($job);
        $this->assertSame(['করিম' => 7000], $this->commission($job));
        $this->assertSame(['করিম' => 5000], $this->entries());
    }

    public function test_no_figure_and_no_sum_beside_a_name_in_the_change_log(): void
    {
        $ostad = $this->mechanic('ওস্তাদ সেলিম', 'contract');
        $this->percent('37.5');
        [$job] = $this->doneBy([[$ostad, 1]], 1000);
        $this->bill($job);
        $rows = DB::table('audit_logs')->where('event', 'like', 'service.garage.mechanic.%')->orWhere('event', 'service.garage.job.hands')->get();
        $this->assertGreaterThanOrEqual(3, $rows->count());

        foreach ($rows as $r) {
            $all = strtr(Ids::without(json_encode($r, JSON_UNESCAPED_UNICODE)), ['৩' => '3', '৭' => '7', '৫' => '5']);
            $this->assertStringNotContainsString('37.5', $all);
            $this->assertStringNotContainsString('3750', $all);
            $this->assertStringNotContainsString('375.00', $all);
        }
    }
}
