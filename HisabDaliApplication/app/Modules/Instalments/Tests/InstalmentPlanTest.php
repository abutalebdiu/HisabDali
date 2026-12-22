<?php

namespace App\Modules\Instalments\Tests;

use App\Models\Schedule;
use App\Models\Voucher;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Instalments\Support\InstalmentMath;
use App\Modules\Instalments\Support\InstalmentMoney;
use App\Modules\Instalments\Support\Instalments;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M13.10 The plan and its money: purchase, instalments, part and more, reversal, early, new terms, opening, cancel. Added by hand (batch 21). */
class InstalmentPlanTest extends TestCase
{
    use InstalmentTestSetup;
    use RefreshDatabase;

    /** @return array<string, string> day => status */
    private function days(InstalmentPlan $plan): array
    {
        return DB::table('schedule_occurrences')->where('schedule_id', $plan->refresh()->schedule_id)->orderBy('due_on')->get()->mapWithKeys(fn ($o) => [substr($o->due_on, 0, 10) => $o->status])->all();
    }

    private function states(InstalmentPlan $plan): array
    {
        return array_column(InstalmentMoney::rows($plan->refresh()), 'state');
    }

    private function refused(string $code, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$code);
        } catch (VoucherException $e) {
            $this->assertSame('instalment_'.$code, $e->codeKey);
            $this->assertStringNotContainsString('instalments.', $e->getMessage());
        }
    }

    public function test_the_parts_always_add_up_to_the_paisa(): void
    {
        foreach ([[10000001, 7, 333333], [46000000, 10, 6000000], [101, 100, 50], [999999999999, 520, 123456789012], [1000, 3, 0], [500, 3, 500], [4567800, 11, 1]] as [$total, $count, $interest]) {
            $amounts = InstalmentMath::equal($total, $count);
            $parts = InstalmentMath::split($amounts, $interest);
            $this->assertCount($count, $amounts);
            $this->assertSame($total, array_sum($amounts));
            $this->assertGreaterThan(0, min($amounts));
            $this->assertCount(1, array_unique(array_slice($amounts, 0, -1)));
            $this->assertSame($interest, array_sum(array_column($parts, 'interest')));
            $this->assertSame($total - $interest, array_sum(array_column($parts, 'principal')));
            $this->assertGreaterThanOrEqual(0, min(array_column($parts, 'principal')));
        }

        $this->assertSame([33300, 33300, 33400], InstalmentMath::equal(100000, 3));
        $this->assertSame([5000, 5000, 2000], InstalmentMath::byAmount(12000, 5000));
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], InstalmentMath::dates('2027-01-31', 'monthly', 1, 3));
    }

    public function test_buying_posts_the_price_the_money_and_the_debt(): void
    {
        $asset = $this->vehicle();
        $plan = $this->buy(['asset_id' => $asset->id]);

        $this->assertStringStartsWith('KS-26-', $plan->code);
        $this->assertSame([50000000, -10000000, -40000000, 0], [$this->net('1400'), $this->net('1010'), $this->net('2120'), $this->net('5210')]);
        $this->assertSame('asset_purchase', $plan->firstVoucher->voucher_type);
        $this->assertStringStartsWith('AP-', $plan->firstVoucher->number);
        $this->assertSame((string) $asset->id, (string) DB::table('ledger_lines')->where('account_id', $this->account('1400'))->value('asset_id'));
        $this->assertSame((string) $plan->party_id, (string) DB::table('ledger_lines')->where('account_id', $this->account('2120'))->value('party_id'));

        $asset->refresh();
        $this->assertSame([50000000, '2026-09-10'], [$asset->purchase_cost_paisa, $asset->purchase_date->toDateString()]);
        $this->assertTrue($plan->party->roles()->where('role_key', 'supplier')->exists());

        $rows = InstalmentMoney::rows($plan);
        $this->assertCount(10, $rows);
        $this->assertSame([4600000, 4000000, 600000], [$rows[0]['amount'], $rows[0]['principal'], $rows[0]['interest']]);
        $this->assertSame(['late', 'late', 'late', 'upcoming'], array_slice($this->states($plan), 0, 4));
        $this->assertSame(['owed' => 40000000, 'interest' => 0, 'paid' => 0, 'left' => 46000000], InstalmentMoney::of($plan));

        $schedule = $plan->schedule;
        $this->assertSame(['instalment_due', (string) $plan->id, 4600000], [$schedule->schedule_type, $schedule->getAttribute('attributes')['plan_id'], $schedule->amount_paisa]);
        $this->assertSame(['2026-10-10', '2026-11-10', '2026-12-10', '2027-01-10', '2027-02-10'], array_keys($this->days($plan)));
    }

    public function test_instalments_follow_the_money_and_a_reversal_opens_them_again(): void
    {
        $plan = $this->buy();
        $first = $this->give($plan, 4600000);
        $this->assertStringStartsWith('AI-', $first->number);
        $this->assertSame([-36000000, 600000, -14600000], [$this->net('2120'), $this->net('5210'), $this->net('1010')]);
        $this->assertSame((string) $plan->asset_id, (string) DB::table('ledger_lines')->where('account_id', $this->account('5210'))->value('asset_id'));

        // More than one goes on to the next, less leaves a part.
        $this->give($plan, 6900000);
        $this->assertSame(['paid', 'paid', 'late', 'upcoming'], array_slice($this->states($plan), 0, 4));
        $this->assertSame([2300000, 2300000], [InstalmentMoney::rows($plan)[2]['paid'], InstalmentMoney::rows($plan)[2]['left']]);
        $this->assertSame('done', $this->days($plan)['2026-11-10']);
        $this->assertNotSame('done', $this->days($plan)['2026-12-10']);

        // The first one is taken back: the money that is left counts from the front again.
        Vouchers::reverse($first, 'ভুল তারিখে লেখা হয়েছিল', $this->owner['user']->id);
        $this->assertSame(['paid', 'late', 'late'], array_slice($this->states($plan), 0, 3));
        $this->assertNotSame('done', $this->days($plan)['2026-11-10']);
        $this->assertSame(46000000 - 6900000, InstalmentMoney::of($plan)['left']);

        $this->refused('more_than_left', fn () => $this->give($plan, 46000000 - 6900000 + 1));
        $this->refused('paid_before_buying', fn () => $this->give($plan, 100, '2026-09-09'));

        $this->give($plan, 46000000 - 6900000);
        $plan->refresh();
        $this->assertTrue($plan->isSettled());
        // Whatever came in between, the interest is exact at the end.
        $this->assertSame([0, 6000000], [$this->net('2120'), $this->net('5210')]);
        $this->assertSame([Schedule::COMPLETED, 'settled'], [$plan->schedule->status, DB::table('operations')->where('id', $plan->operation_id)->value('status')]);
        $this->assertSame(['done'], array_values(array_unique($this->days($plan))));
        $this->refused('not_running', fn () => $this->give($plan, 100));
    }

    public function test_odd_sums_paid_in_small_parts_end_exactly(): void
    {
        $plan = $this->buy(['price_paisa' => 10000001, 'down_paisa' => 0, 'charge_paisa' => 777777, 'count' => 7]);
        $this->assertSame(0, $plan->firstVoucher->lines()->where('line_kind', 'payment')->count());

        foreach ([1, 333333, 1000000, 2, 5555555, 99] as $paisa) {
            $this->give($plan, $paisa);
        }

        $this->give($plan, InstalmentMoney::of($plan->refresh())['left']);
        $this->assertTrue($plan->refresh()->isSettled());
        $this->assertSame([0, 777777, -10777778], [$this->net('2120'), $this->net('5210'), $this->net('1010')]);
    }

    public function test_the_same_form_sent_twice_writes_once(): void
    {
        $key = (string) Str::uuid7();
        $data = ['party_id' => $this->party()->id, 'client_uuid' => $key, 'new_asset' => ['type' => 'vehicle', 'name' => 'নতুন অটো']];
        $plan = $this->buy($data);
        $this->assertSame($plan->id, $this->buy($data)->id);
        $this->assertSame(1, InstalmentPlan::query()->count());
        $this->assertSame('নতুন অটো', $plan->asset->name);

        $pay = (string) Str::uuid7();
        $one = $this->give($plan, 4600000, more: ['client_uuid' => $pay]);
        $this->assertSame($one->id, $this->give($plan, 4600000, more: ['client_uuid' => $pay])->id);
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'asset_instalment')->count());

        $this->refused('asset_has_plan', fn () => $this->buy(['asset_id' => $plan->asset_id]));
        $this->refused('name_taken', fn () => $this->buy(['new_asset' => ['type' => 'vehicle', 'name' => ' নতুন  অটো']]));
    }

    public function test_paying_everything_early_drops_interest_that_is_not_due(): void
    {
        $plan = $this->buy();
        $one = $this->give($plan, 4600000);
        // Three instalments are due by today, one of them is paid: two of ৳6,000 interest are fair.
        $this->assertSame(['least' => 36000000, 'fair' => 37200000, 'most' => 41400000], InstalmentMoney::early($plan->refresh()));

        $settle = fn (int $paisa) => Instalments::settle($plan, ['voucher_date' => '2026-12-22', 'account_id' => $this->account('1010'), 'amount_paisa' => $paisa], $this->owner['user']->id);
        $this->refused('settle_range', fn () => $settle(35999999));
        $this->refused('settle_range', fn () => $settle(41400001));
        $voucher = $settle(37200000);
        $plan->refresh();
        $this->assertSame([InstalmentPlan::SETTLED, 4200000, 0], [$plan->state, $plan->rebate_paisa, InstalmentMoney::of($plan)['left']]);
        $this->assertSame([0, 1800000], [$this->net('2120'), $this->net('5210')]);
        $this->assertSame(['paid'], array_values(array_unique($this->states($plan))));

        $this->refused('settlement_first', fn () => Instalments::reverse($plan, $one, 'আগের কিস্তি ভুল ছিল'));
        Instalments::reverse($plan, $voucher, 'বিক্রেতা রাজি হননি আসলে');
        $plan->refresh();
        $this->assertSame([InstalmentPlan::ACTIVE, 0, 41400000], [$plan->state, $plan->rebate_paisa, InstalmentMoney::of($plan)['left']]);
        $this->assertSame(Schedule::ACTIVE, $plan->schedule->status);
        $this->assertSame(['2026-10-10', '2026-11-10', '2026-12-10', '2027-01-10', '2027-02-10'], array_keys($this->days($plan)));
        $this->assertSame('done', $this->days($plan)['2026-10-10']);
    }

    public function test_new_terms_for_the_rest(): void
    {
        $plan = $this->buy();
        $one = $this->give($plan, 4600000);
        $this->give($plan, 1000000);
        $old = $plan->refresh()->schedule_id;
        $change = fn (array $more = []) => Instalments::change($plan, $more + ['first_due_on' => '2027-01-15', 'freq' => 'monthly', 'every' => 1, 'count' => 20, 'reason' => 'গাড়ি এক মাস বসে ছিল', 'version' => $plan->refresh()->version], $this->owner['user']->id);
        $change();
        $plan->refresh();

        $this->assertSame(['owed' => 35130435, 'left' => 40400000], array_intersect_key(InstalmentMoney::of($plan), ['owed' => 1, 'left' => 1]));
        $rows = InstalmentMoney::rows($plan);
        $this->assertCount(22, $rows);
        $this->assertSame([1000000, 'paid', 2020000, '2027-01-15'], [$rows[1]['amount'], $rows[1]['state'], $rows[2]['amount'], $rows[2]['due_on']]);
        $this->assertSame([40000000, 6000000], [array_sum(array_column($rows, 'principal')), array_sum(array_column($rows, 'interest'))]);
        $this->assertNotSame($old, $plan->schedule_id);
        $this->assertSame([Schedule::CANCELLED, 0], [Schedule::query()->find($old)->status, DB::table('schedule_occurrences')->where('schedule_id', $old)->where('status', '!=', 'done')->count()]);
        $this->assertSame(['2027-01-15', '2027-02-15'], array_keys($this->days($plan)));

        // An instalment from before the change that is taken back is a day of the plan again.
        Instalments::reverse($plan, $one, 'প্রথম কিস্তি আসলে দেওয়া হয়নি');
        $this->assertArrayHasKey('2026-10-10', $this->days($plan));
        $this->assertSame(45000000, InstalmentMoney::of($plan->refresh())['left']);

        // By the sum, with other interest; what is owed without interest stays.
        $owed = InstalmentMoney::of($plan)['owed'];
        $change(['count' => 0, 'instalment_paisa' => 5000000, 'charge_left_paisa' => 0, 'freq' => 'weekly', 'every' => 2]);
        $plan->refresh();
        $money = InstalmentMoney::of($plan);
        $this->assertSame([$owed, $owed], [$money['owed'], $money['left']]);
        $this->assertSame($owed, array_sum(array_column(array_filter(InstalmentMoney::rows($plan), fn ($r) => $r['state'] !== 'paid'), 'left')));
        $this->assertSame(2, $plan->termChanges()->count());
        $this->refused('changed_elsewhere', fn () => $change(['version' => 1]));
        $this->refused('first_before_buying', fn () => $change(['first_due_on' => '2026-09-01']));

        $this->give($plan, $money['left']);
        $this->assertTrue($plan->refresh()->isSettled());
        $this->assertSame(0, $this->net('2120'));
        $this->assertSame($plan->charge_paisa, $this->net('5210'));
    }

    public function test_a_plan_from_before_brings_only_the_debt(): void
    {
        $asset = $this->vehicle();
        $plan = $this->buy(['asset_id' => $asset->id, 'is_opening' => true, 'opening_on' => '2026-12-01', 'bought_on' => '2025-06-01', 'price_paisa' => 20000000, 'charge_paisa' => null, 'instalment_paisa' => 2200000, 'count' => 10, 'first_due_on' => '2026-12-05']);

        $this->assertSame(['opening_balance', 0, 2000000], [$plan->firstVoucher->voucher_type, $plan->down_paisa, $plan->charge_paisa]);
        $this->assertSame([0, -20000000, 20000000, 0], [$this->net('1400'), $this->net('2120'), $this->net('3030'), $this->net('1010')]);
        $this->assertSame(['2025-06-01', null], [$asset->refresh()->purchase_date->toDateString(), $asset->purchase_cost_paisa]);
        $this->refused('paid_before_buying', fn () => $this->give($plan, 100, '2026-11-30'));

        $paid = $this->give($plan, 2200000, '2026-12-05');
        $this->assertSame([-18000000, 200000], [$this->net('2120'), $this->net('5210')]);
        $this->refused('instalments_first', fn () => Vouchers::reverse($plan->firstVoucher, 'আগের হিসাব ভুল ছিল'));
        Vouchers::reverse($paid, 'কিস্তিটা দেওয়া হয়নি');
        Vouchers::reverse($plan->firstVoucher, 'আগের হিসাব ভুল ছিল');
        $this->assertTrue($plan->refresh()->isCancelled());
        $this->assertSame([0, 0], [$this->net('2120'), $this->net('3030')]);
        $this->assertNull($asset->refresh()->purchase_date);
    }

    public function test_cancelling_takes_the_purchase_back_and_frees_the_thing(): void
    {
        $asset = $this->vehicle(fields: ['purchase_date' => '2026-09-01']);
        $plan = $this->buy(['asset_id' => $asset->id]);
        $paid = $this->give($plan, 4600000);
        $this->refused('instalments_first', fn () => Instalments::cancel($plan, 'কেনা হয়নি শেষ পর্যন্ত'));
        Instalments::reverse($plan, $paid, 'কিস্তিটা দেওয়া হয়নি');
        Instalments::cancel($plan->refresh(), 'কেনা হয়নি শেষ পর্যন্ত');

        $plan->refresh();
        $this->assertSame([InstalmentPlan::CANCELLED, Schedule::CANCELLED], [$plan->state, $plan->schedule->status]);
        $this->assertSame([0, 0, 0, 0], [$this->net('1400'), $this->net('1010'), $this->net('2120'), $this->net('5210')]);
        $this->assertSame(['2026-09-01', null], [$asset->refresh()->purchase_date->toDateString(), $asset->purchase_cost_paisa]);
        $this->assertSame(['owed' => 0, 'interest' => 0, 'paid' => 0, 'left' => 0], InstalmentMoney::of($plan));
        $this->assertTrue($this->buy(['asset_id' => $asset->id])->isActive());
    }

    public function test_sums_that_cannot_be(): void
    {
        $this->refused('down_too_high', fn () => $this->buy(['down_paisa' => 50000000]));
        $this->refused('instalments_too_small', fn () => $this->buy(['charge_paisa' => null, 'instalment_paisa' => 3000000]));
        $this->refused('charge_or_instalment', fn () => $this->buy(['instalment_paisa' => 5000000]));
        $this->refused('too_many', fn () => $this->buy(['price_paisa' => 10000005, 'down_paisa' => 10000000, 'charge_paisa' => 0]));
        $this->refused('too_long', fn () => $this->buy(['count' => 100, 'every' => 12]));
        $this->refused('asset_not_own', fn () => $this->buy(['asset_id' => $this->vehicle('ভাড়ার গাড়ি', ['ownership' => 'hired', 'owner_party_id' => $this->party()->id])->id]));
        $this->assertSame([0, 0], [InstalmentPlan::query()->count(), DB::table('operations')->where('operation_type', 'instalment_purchase')->count()]);
    }

    public function test_the_tables_go_and_come_back_with_rows_in_them(): void
    {
        $plan = $this->buy();
        $this->give($plan, 4600000);
        $migration = require app_path('Modules/Instalments/Database/Migrations/2026_12_26_101000_create_instalment_plans_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('instalment_plans'));
        $migration->up();
        $this->assertSame(0, InstalmentPlan::query()->count());
        $this->assertStringEndsWith('-0002', $this->buy(['asset_id' => $this->vehicle('দ্বিতীয়')->id])->code);
    }
}
