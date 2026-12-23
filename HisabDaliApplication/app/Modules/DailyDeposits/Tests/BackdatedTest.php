<?php

namespace App\Modules\DailyDeposits\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\DailyDeposits\Support\BackdatedList;
use App\Modules\DailyDeposits\Support\DayBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M38.05 Written later than its day: asked why, marked, in the list and in the audit log. Added by hand (batch 22). */
class BackdatedTest extends TestCase
{
    use DailyTestSetup, RefreshDatabase;

    /** @return list<array{0: string, 1: string, 2: string, 3: int}> event, what was done, day, days */
    private function logs(Business $business): array
    {
        return AuditLog::query()->withoutGlobalScopes()->where('business_id', $business->id)->where('event', 'like', 'transport.collection.%.backdated')->orderBy('id')->get()
            ->map(fn (AuditLog $l) => [str_replace(['transport.collection.', '.backdated'], '', $l->event), $l->meta['did'], $l->meta['day'], (int) $l->meta['days']])->all();
    }

    public function test_a_past_day_asks_why_and_loses_nothing(): void
    {
        [, $business, $driver] = $this->ready();
        $this->clockAt('2026-12-25 12:00');
        DayBook::run();
        $row = $this->row($business);
        $bare = array_diff_key($this->typed($row, '৭০০'), ['late_reason' => 1]);
        $this->get(route('panel.daily_deposits.index', ['day' => self::DAY]))->assertOk()->assertSee('কেন পরে লিখছেন?')->assertSee('এই দিনটা ২ দিন আগের।');
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertDontSee('কেন পরে লিখছেন?');
        $this->post(route('panel.daily_deposits.store'), $bare)->assertSessionHasErrors(['late_reason' => 'এই দিনটা ২ দিন আগের। কেন পরে লিখছেন লিখুন।'])->assertSessionHasInput('rows');
        $this->post(route('panel.daily_deposits.stood', $row), ['rows' => [(string) $row->id => ['reason' => 'sick']]])->assertSessionHasErrors(['late_reason', "rows.{$row->id}.day"]);
        $this->assertSame([[], 0, 210000], [$this->logs($business), DailyDeposit::query()->count(), $this->owes($business, $driver)]);

        $this->post(route('panel.daily_deposits.store'), ['late_reason' => 'নেট ছিল না'] + $bare)->assertSessionHasNoErrors();
        $deposit = DailyDeposit::query()->sole();
        $this->assertSame([2, 'নেট ছিল না'], [$deposit->late_days, $deposit->late_reason]);

        foreach ([route('panel.daily_deposits.index', ['day' => self::DAY]), route('panel.daily_deposits.driver', $driver), route('panel.daily_deposits.show', $deposit), route('panel.vouchers.show', $deposit->voucher_id)] as $url) {
            $this->get($url)->assertOk()->assertSee('পেছনের তারিখের এন্ট্রি, ২ দিন পরে লেখা')->assertSee('২৫-১২-২০২৬ ১২:০০')->assertSee('নেট ছিল না');
        }

        $this->get(route('panel.daily_deposits.receipt', $deposit))->assertOk()->assertSee('পেছনের তারিখের এন্ট্রি, ২ দিন পরে লেখা');
        $this->assertSame([['daily_deposit', 'written', self::DAY, 2]], $this->logs($business));

        // A rule changed later moves no old mark; with the question off nothing is asked, the mark stays.
        $this->rules($business, ['late_ask' => 0]);
        $this->openBusinessAs($business->owner, $business->fresh());
        $next = $this->row($business, '2026-12-24');
        $this->post(route('panel.daily_deposits.change', $next), ['rows' => [(string) $next->id => ['due' => '৪০০']]])->assertSessionHasNoErrors();
        $this->assertSame([1, null], [$next->fresh()->late_days, $next->fresh()->late_reason]);
        $this->get(route('panel.vouchers.show', $next->fresh()->due_voucher_id))->assertOk()->assertSee('১ দিন পরে লেখা')->assertSee('কারণ লেখা নেই');
    }

    public function test_the_morning_after_does_not_count_until_ten(): void
    {
        [, $business] = $this->ready();
        $this->clockAt('2026-12-24 09:59');
        $bare = fn (string $amount) => array_diff_key($this->typed($this->row($business), $amount), ['late_reason' => 1]);
        $this->post(route('panel.daily_deposits.store'), $bare('100'))->assertSessionHasNoErrors();
        $this->assertSame([0, []], [DailyDeposit::query()->sole()->late_days, $this->logs($business)]);
        // The page still says on which day it was written.
        $this->get(route('panel.daily_deposits.index', ['day' => self::DAY]))->assertOk()->assertSee('(২৪-১২-২০২৬ তারিখে লেখা)')->assertDontSee('কেন পরে লিখছেন?');
        $this->clockAt('2026-12-24 10:00');
        $this->post(route('panel.daily_deposits.store'), $bare('100'))->assertSessionHasErrors('late_reason');
        $this->rules($business, ['late_until' => 0]);
        $this->clockAt('2026-12-25 00:30');
        $this->openBusinessAs($business->owner, $business->fresh());
        DayBook::run();
        $yesterday = $this->row($business, '2026-12-24');
        $this->post(route('panel.daily_deposits.store'), array_diff_key($this->typed($yesterday, '100'), ['late_reason' => 1]))->assertSessionHasErrors('late_reason');
    }

    public function test_the_list_with_every_kind_person_dates_and_paper(): void
    {
        [$user, $business, $driver] = $this->ready();
        $this->clockAt('2026-12-27 12:00');
        DayBook::run();
        $late = ['late_reason' => 'ফোন নষ্ট ছিল'];
        $say = function (string $day, string $do, array $more = []) use ($business, $late) {
            $row = $this->row($business, $day);
            $this->post(route('panel.daily_deposits.'.$do, $row), $late + ['rows' => [(string) $row->id => $more]])->assertSessionHasNoErrors();
        };
        $say('2026-12-24', 'stood', ['reason' => 'sick']);
        $say('2026-12-25', 'change', ['due' => '500']);
        $say('2026-12-26', 'change', ['due' => '500']);
        $say('2026-12-26', 'again');
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '100', ['let_day' => self::DAY, 'for' => (string) $this->row($business)->id, 'let_late' => 'পরে ঠিক হয়েছে']))->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('write_off', '50', ['let_day' => '2026-12-25']))->assertSessionHasErrors('let_late');
        $onTime = $this->pay($this->row($business, '2026-12-27'), '300');

        // Somebody else, a day later: one late deposit, and one of the day before taken back.
        $staff = $this->signInStaff($business, 'manager');
        $this->clockAt('2026-12-28 12:00');
        $this->pay($this->row($business), '200');
        $this->post(route('panel.daily_deposits.reverse', $onTime), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $id = (string) $business->id;
        $kinds = fn (?string $by = null, string $from = '2026-12-01', string $to = '2026-12-31') => BackdatedList::sums(BackdatedList::query($id, $from, $to, $by));
        $this->assertSame(['deposit' => ['count' => 1, 'paisa' => 20000], 'waiver' => ['count' => 1, 'paisa' => 10000], 'stood' => ['count' => 1, 'paisa' => 70000], 'changed' => ['count' => 1, 'paisa' => 50000], 'again' => ['count' => 1, 'paisa' => 70000], 'reversed' => ['count' => 1, 'paisa' => 30000]], $kinds());
        $this->assertSame(['deposit', 'reversed'], array_keys($kinds((string) ($staff['user'] ?? auth()->user())->id)));
        $this->assertSame(['deposit', 'reversed'], array_keys($kinds(null, '2026-12-28')));
        $this->assertSame([], $kinds(null, '2026-12-01', '2026-12-26'));

        // Everything, and every change and reversal of a past day (the due under a change too), is in the audit log.
        $logs = $this->logs($business);

        foreach ([['day', 'stood', '2026-12-24', 3], ['day', 'changed', '2026-12-25', 2], ['day', 'changed', '2026-12-26', 1], ['day', 'again', '2026-12-26', 1], ['daily_waiver', 'written', self::DAY, 4], ['daily_deposit', 'written', self::DAY, 5], ['daily_deposit', 'reversed', '2026-12-27', 1], ['daily_due', 'reversed', '2026-12-24', 3]] as $line) {
            $this->assertContains($line, $logs);
        }

        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'transport.collection.daily_waiver.backdated')->sole();
        $this->assertSame(['2026-12-27 12:00:00', 'পরে ঠিক হয়েছে', 'পেছনের তারিখ 23-12-2026: 4 দিন পরে লেখা হয়েছে'], [$log->meta['written_at'], $log->meta['reason'], $log->summary]);

        $page = fn (array $q = []) => $this->get(route('panel.daily_backdated.index', $q))->assertOk();
        $page()->assertSee('পরে বাতিল')->assertSee('ফোন নষ্ট ছিল')->assertSee('পরে ঠিক হয়েছে')->assertSee('ভুল অঙ্ক লেখা হয়েছিল')->assertSee('রহিম')->assertSee($user->name);
        $page(['by' => (string) $user->id])->assertSee('ফোন নষ্ট ছিল')->assertDontSee('ভুল অঙ্ক লেখা হয়েছিল');
        $page(['from' => '২০২৬-১২-২৮', 'to' => '2026-12-28'])->assertSee('ভুল অঙ্ক লেখা হয়েছিল')->assertDontSee('ফোন নষ্ট ছিল');
        $page(['from' => 'x', 'to' => '2026-02-31', 'by' => 'x'])->assertSee('ফোন নষ্ট ছিল');
        $page(['print' => 1])->assertSee('window.print()', false)->assertSee('পরে ঠিক হয়েছে');

        $this->signInStaff($business, 'data_entry');
        $this->get(route('panel.daily_backdated.index'))->assertForbidden();
        $this->owner();
        $page()->assertSee('এই সময়ে পেছনের তারিখে কিছু লেখা হয়নি।');
    }

    public function test_rows_from_before_get_their_mark_and_the_migration_runs_back_and_forth(): void
    {
        [, $business, $driver] = $this->ready();
        $this->pay($this->row($business), '100');
        $this->pay($this->row($business), '50');
        $this->clockAt('2026-12-26 12:00');
        DayBook::run();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '100'))->assertSessionHasNoErrors();
        $say = $this->row($business, '2026-12-24');
        $this->post(route('panel.daily_deposits.change', $say), ['late_reason' => 'পরীক্ষা', 'rows' => [(string) $say->id => ['due' => '500']]])->assertSessionHasNoErrors();
        // 08:00 and 11:00 of the next morning in Dhaka.
        [$a, $b] = DailyDeposit::query()->orderBy('id')->pluck('id')->all();
        DB::table('daily_deposits')->where('id', $a)->update(['created_at' => '2026-12-24 02:00:00']);
        DB::table('daily_deposits')->where('id', $b)->update(['created_at' => '2026-12-24 05:00:00']);
        $migration = require base_path('app/Modules/DailyDeposits/Database/Migrations/2026_12_27_101000_add_let_offs_and_late_marks.php');
        $migration->down();
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('daily_let_offs'));
        $migration->up();
        $this->assertSame([0, 1, 2, 0], [DailyDeposit::query()->find($a)->late_days, DailyDeposit::query()->find($b)->late_days, $this->row($business, '2026-12-24')->late_days, DailyLetOff::query()->count()]);
    }
}
