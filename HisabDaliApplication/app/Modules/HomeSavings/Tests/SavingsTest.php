<?php

namespace App\Modules\HomeSavings\Tests;

use App\Modules\Notifications\Models\Notification;
use App\Models\Schedule;
use App\Models\Voucher;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\HomeSavings\Models\HomeSaving;
use App\Modules\HomeSavings\Support\HomeException;
use App\Modules\HomeSavings\Support\SavingDays;
use App\Modules\HomeSavings\Support\Savings;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleJob;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M52.03 The money and the days of savings. Added by hand (batch 32). */
class SavingsTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHome();
    }

    /** @param array<string, mixed> $more */
    private function saving(string $kind = 'dps', array $more = []): HomeSaving
    {
        return Savings::save($this->home, null, $more + ['kind' => $kind, 'name' => 'হৃদয়ের বিয়ে', 'place' => 'মেঘনা ব্যাংক', 'number' => 'DPS-77894521', 'instalment_paisa' => 2000_00, 'from_on' => '2026-10-05', 'until_on' => '2031-10-05',
            'pay_freq' => $kind === 'dps' ? 'monthly' : null, 'pay_from' => $kind === 'dps' ? '2026-10-05' : null, 'words' => 'বোনকে বলা হয়নি', 'form_key' => (string) Str::uuid()], $this->homeUserId);
    }

    /** @param array<string, mixed> $more */
    private function pay(HomeSaving $saving, int $paisa, array $more = []): Voucher
    {
        return Savings::pay($saving, $more + ['amount_paisa' => $paisa, 'day' => '2026-12-24', 'account_id' => $this->homeAccount('1020'), 'form_key' => (string) Str::uuid()], $this->homeUserId);
    }

    /** @param array<string, mixed> $more */
    private function back(HomeSaving $saving, string $way, array $more): ?Voucher
    {
        return Savings::back($saving, $more + ['way' => $way, 'day' => '2026-12-24', 'account_id' => $this->homeAccount('1020'), 'form_key' => (string) Str::uuid()], $this->homeUserId);
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail("Not refused: {$reason}");
        } catch (HomeException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());
        }
    }

    public function test_what_was_there_before_leaves_the_cash_alone_and_money_put_in_now_leaves_the_bank(): void
    {
        $saving = $this->saving('fdr', ['already_paisa' => 100000_00, 'already_on' => '2026-11-30', 'first_paisa' => 5000_00, 'account_id' => $this->homeAccount('1020')]);
        $this->assertSame(105000_00, $this->homeBooks('1510'));
        $this->assertSame(-100000_00, $this->homeBooks('3030'));
        $this->assertSame(45000_00, $this->homeBooks('1020'));
        $this->assertSame(10000_00, $this->homeBooks('1010'));
        $this->assertSame(0, $this->homeBooks('5290'));
        $row = Savings::figures($this->home)[0];
        $this->assertSame([105000_00, 0, 0, 'fdr', (string) $saving->id], [$row['held'], $row['profit'], $row['tax'], $row['kind'], (string) $row['saving']->id]);
        $this->assertSame(100000_00, Savings::figures($this->home, '2026-12-01')[0]['held']);
    }

    public function test_an_instalment_is_written_once_and_missed_ones_are_only_shown(): void
    {
        $saving = $this->saving();
        $open = SavingDays::open($saving, '2026-12-24');
        $this->assertSame(['2026-10-05', '2026-11-05', '2026-12-05'], $open['missing']);
        $this->assertSame('2027-01-05', $open['next']);

        $key = (string) Str::uuid();
        $first = $this->pay($saving, 2000_00, ['for_day' => '2026-12-05', 'form_key' => $key]);
        $this->assertSame((string) $first->id, (string) $this->pay($saving, 2000_00, ['for_day' => '2026-12-05', 'form_key' => $key])->id);
        $this->assertSame(2000_00, Savings::held($saving));
        $this->assertStringStartsWith('HJ-', $first->number);
        $this->refused('written', fn () => $this->pay($saving, 2000_00, ['for_day' => '2026-12-05']));
        $this->refused('written', fn () => $this->pay($saving, 2000_00, ['for_day' => '2026-12-06']));
        $this->assertSame(['2026-10-05', '2026-11-05'], SavingDays::open($saving->fresh(), '2026-12-24')['missing']);
        $this->assertSame('done', DB::table('schedule_occurrences')->where('schedule_id', $saving->fresh()->pay_schedule_id)->where('due_on', '2026-12-05')->value('status'));

        Savings::undo($saving, $first, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $this->assertSame(0, Savings::held($saving));
        $this->assertSame(3, count(SavingDays::open($saving->fresh(), '2026-12-24')['missing']));
        $this->assertNotSame('done', DB::table('schedule_occurrences')->where('schedule_id', $saving->fresh()->pay_schedule_id)->where('due_on', '2026-12-05')->value('status'));
    }

    public function test_cashing_in_at_the_end_follows_the_paper_of_the_bank(): void
    {
        $saving = $this->saving('fdr', ['until_on' => '2026-12-20', 'already_paisa' => 100000_00, 'already_on' => '2026-11-30']);
        $this->assertTrue($saving->hasEnded('2026-12-24'));
        $this->refused('sums', fn () => $this->back($saving, 'all', ['profit_paisa' => 9000_00, 'tax_paisa' => 900_00, 'charge_paisa' => 500_00, 'got_paisa' => 107000_00]));
        $this->refused('less', fn () => $this->back($saving, 'all', ['got_paisa' => 97000_00]));
        $this->refused('account', fn () => $this->back($saving, 'all', ['got_paisa' => 100000_00, 'account_id' => null]));

        $voucher = $this->back($saving, 'all', ['profit_paisa' => 9000_00, 'tax_paisa' => 900_00, 'charge_paisa' => 500_00, 'got_paisa' => 107600_00]);
        $this->assertSame([0, -9000_00, 900_00, 500_00, 157600_00], [$this->homeBooks('1510'), $this->homeBooks('4987'), $this->homeBooks('5973'), $this->homeBooks('5220'), $this->homeBooks('1020')]);
        $this->assertSame([109000_00, 107600_00], [(int) $voucher->total_paisa, (int) $voucher->paid_paisa]);
        $this->assertNull($voucher->metaValue('early'));
        $saving->refresh()->load('operation');
        $this->assertSame(HomeSaving::COMPLETED, $saving->state());
        $this->assertNull($saving->end_schedule_id);
        $this->assertSame([0, 9000_00, 900_00], array_values(array_intersect_key(Savings::figures($this->home)[0], array_flip(['held', 'profit', 'tax']))));
        $this->refused('over', fn () => $this->pay($saving, 100_00));

        // Taken back from the page of vouchers: it runs again, with its last day.
        Vouchers::reverse($voucher, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $saving = $saving->fresh('operation');
        $this->assertSame(HomeSaving::ACTIVE, $saving->state());
        $this->assertNotNull($saving->end_schedule_id);
        $this->assertSame(100000_00, Savings::held($saving));
        $this->assertSame(50000_00, $this->homeBooks('1020'));
    }

    public function test_a_part_a_broken_one_and_the_profit_of_a_certificate(): void
    {
        $saving = $this->saving('certificate', ['until_on' => '2029-12-01', 'already_paisa' => 200000_00, 'already_on' => '2026-11-30']);
        $this->back($saving, 'profit', ['profit_paisa' => 5000_00, 'tax_paisa' => 500_00, 'got_paisa' => 4500_00]);
        $this->assertSame(200000_00, Savings::held($saving));
        $this->refused('got', fn () => $this->back($saving, 'profit', ['got_paisa' => 0]));
        $this->refused('more', fn () => $this->back($saving, 'part', ['principal_paisa' => 200000_01, 'got_paisa' => 200000_01]));

        // More came than the part: the rest is profit, nobody has to work it out.
        $part = $this->back($saving, 'part', ['principal_paisa' => 50000_00, 'got_paisa' => 50300_00]);
        $this->assertSame(150000_00, Savings::held($saving));
        $this->assertSame(-5300_00, $this->homeBooks('4987'));

        // Broken early: the bank keeps profit it gave before.
        $all = $this->back($saving, 'all', ['got_paisa' => 146000_00, 'charge_paisa' => 4000_00]);
        $this->assertTrue($all->metaValue('early'));
        $this->assertSame([0, 4000_00], [Savings::held($saving), $this->homeBooks('5220')]);

        // The part before can be undone, since that only puts money back in.
        Savings::undo($saving, $part, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $this->assertSame(50000_00, Savings::held($saving));
    }

    public function test_a_new_term_with_the_profit_added_and_its_undo(): void
    {
        $saving = $this->saving('fdr', ['until_on' => '2026-12-20', 'already_paisa' => 100000_00, 'already_on' => '2026-11-30']);
        $this->refused('until_new', fn () => $this->back($saving, 'renew', ['until_on' => '2026-12-24']));
        $this->refused('sums_renew', fn () => $this->back($saving, 'renew', ['until_on' => '2027-12-20', 'profit_paisa' => 100_00, 'tax_paisa' => 200_00]));
        $voucher = $this->back($saving, 'renew', ['until_on' => '2027-12-20', 'profit_paisa' => 9000_00, 'tax_paisa' => 900_00, 'charge_paisa' => 100_00, 'got_paisa' => 3000_00]);
        $this->assertSame([105000_00, -9000_00, 53000_00], [Savings::held($saving), $this->homeBooks('4987'), $this->homeBooks('1020')]);
        $saving = $saving->fresh('operation');
        $this->assertSame(['2027-12-20', '2027-12-20'], [$saving->until_on->toDateString(), $saving->operation->planned_end_on->toDateString()]);

        Vouchers::reverse($voucher, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $this->assertSame('2026-12-20', $saving->fresh()->until_on->toDateString());
        $this->assertSame(100000_00, Savings::held($saving));

        // Without any profit only the day changes.
        $this->assertNull($this->back($saving, 'renew', ['until_on' => '2027-12-20']));
        $this->assertSame('2027-12-20', $saving->fresh()->until_on->toDateString());
    }

    public function test_money_taken_out_later_keeps_what_was_put_in(): void
    {
        $saving = $this->saving('goal', ['target_paisa' => 500000_00]);
        $in = $this->pay($saving, 3000_00);
        $this->back($saving, 'part', ['principal_paisa' => 2500_00, 'got_paisa' => 2500_00]);
        $this->expectException(VoucherException::class);
        Vouchers::reverse($in, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
    }

    public function test_a_goal_says_what_is_missing_and_a_full_one_is_not_dropped(): void
    {
        $saving = $this->saving('goal', ['target_paisa' => 120000_00, 'until_on' => '2027-12-20', 'instalment_paisa' => null]);
        $this->pay($saving, 1000_00);
        $this->assertSame(['target' => 120000_00, 'missing' => 119000_00, 'months' => 12, 'monthly' => 9917_00], Savings::goal($saving, 1000_00, '2026-12-24'));
        $this->refused('full', fn () => Savings::move($saving, HomeSaving::CANCELLED, $this->homeUserId));
        $this->back($saving, 'part', ['principal_paisa' => 1000_00, 'got_paisa' => 1000_00]);
        Savings::move($saving, HomeSaving::CANCELLED, $this->homeUserId);
        $this->assertSame([], Savings::figures($this->home));
        $this->assertSame(0, Schedule::withoutGlobalScope('business')->where('operation_id', $saving->id)->where('status', 'active')->count());
        Savings::move($saving, HomeSaving::ACTIVE, $this->homeUserId);
        $this->assertCount(1, Savings::figures($this->home));
    }

    public function test_nothing_private_stands_open_in_the_database_or_in_a_notice(): void
    {
        $saving = $this->saving('fdr', ['until_on' => '2027-01-20', 'already_paisa' => 77777_00, 'already_on' => '2026-11-30', 'expected_paisa' => 88888_00, 'rate' => '৯ টাকা হারে']);
        Savings::save($this->home, $saving, ['kind' => 'fdr', 'name' => 'হৃদয়ের ঘর', 'place' => 'মেঘনা ব্যাংক', 'from_on' => '2026-10-05', 'until_on' => '2027-01-20'], $this->homeUserId);
        $this->homeClock('2027-01-15 07:00');
        ScheduleJob::run();
        ReminderJob::run();
        $this->assertGreaterThan(0, Notification::query()->where('type', 'home.saving_end')->count());

        foreach (['home_savings', 'operations', 'schedules', 'schedule_occurrences', 'notifications', 'audit_logs', 'vouchers', 'voucher_lines', 'ledger_entries', 'ledger_lines'] as $table) {
            $all = json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);
            foreach (['হৃদয়', 'মেঘনা', '4521', 'বোনকে', '৯ টাকা', '88888'] as $word) {
                $this->assertStringNotContainsString($word, $all, $table.': '.$word);
            }
            in_array($table, ['notifications', 'audit_logs', 'schedules', 'home_savings'], true) && $this->assertStringNotContainsString('77777', $all, $table);
        }
        $this->assertSame('হৃদয়ের ঘর', $saving->fresh()->name());
    }

    public function test_the_last_day_is_told_thirty_and_seven_days_before_and_on_the_day(): void
    {
        $this->saving('fdr', ['until_on' => '2027-02-20', 'already_paisa' => 1000_00, 'already_on' => '2026-11-30']);
        $told = [];
        foreach (['2027-01-20', '2027-01-21', '2027-01-22', '2027-02-13', '2027-02-14', '2027-02-20', '2027-02-21', '2027-02-22'] as $day) {
            $this->homeClock($day.' 07:00');
            ScheduleJob::run();
            ReminderJob::run();
            $told[$day] = Notification::query()->where('type', 'home.saving_end')->where('channel', Notification::IN_APP)->count();
        }
        $this->assertSame([0, 1, 1, 2, 2, 3, 4, 4], array_values($told));
        $this->assertStringContainsString('/panel/home_savings/', (string) Notification::query()->where('type', 'home.saving_end')->value('url'));
    }

    public function test_an_instalment_that_is_there_is_not_told_of(): void
    {
        $saving = $this->saving('dps', ['pay_from' => '2026-12-25']);
        $this->homeClock('2026-12-24 07:00');
        $this->pay($saving, 2000_00, ['for_day' => '2026-12-25']);
        ReminderJob::run();
        $this->assertSame(0, Notification::query()->where('type', 'home.saving_pay')->count());
        $this->homeClock('2027-01-25 07:00');
        ReminderJob::run();
        $this->assertSame(1, Notification::query()->where('type', 'home.saving_pay')->where('channel', Notification::IN_APP)->count());
    }

    public function test_the_own_copy_shows_the_details_and_a_deleted_account_takes_them_along(): void
    {
        $saving = $this->saving();
        $sets = \App\Modules\DataExports\Support\ExportSets::business($this->home);
        $set = collect($sets['sets'] ?? $sets)->firstWhere('table', 'home_savings');
        $row = \App\Modules\DataExports\Support\ExportSets::clean($set, (array) (clone $set['query'])->first(), 'business');
        $this->assertStringContainsString('মেঘনা ব্যাংক', (string) $row['data']);
        Savings::forget($this->homeUserId);
        $this->assertSame('হৃদয়ের বিয়ে', $saving->fresh()->name());
        $this->home->forceFill(['status' => 'closed'])->save();
        Savings::forget($this->homeUserId);
        $this->assertSame([], $saving->fresh()->content());
        $this->assertSame('DPS', $saving->fresh()->name());
    }

    public function test_a_finished_or_dropped_one_runs_again_when_money_is_in_it_again(): void
    {
        $saving = $this->saving('other', ['until_on' => null, 'already_paisa' => 10000_00, 'already_on' => '2026-11-30']);
        $part = $this->back($saving, 'part', ['principal_paisa' => 4000_00, 'got_paisa' => 4000_00]);
        $this->back($saving, 'all', ['got_paisa' => 6000_00]);
        $this->assertSame(HomeSaving::COMPLETED, $saving->fresh('operation')->state());
        Vouchers::reverse($part, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $this->assertSame([HomeSaving::ACTIVE, 4000_00], [$saving->fresh('operation')->state(), Savings::held($saving)]);

        // The same with one that was given up: its money would be in no list.
        $part = $this->back($saving, 'part', ['principal_paisa' => 4000_00, 'got_paisa' => 4000_00]);
        Savings::move($saving, HomeSaving::CANCELLED, $this->homeUserId);
        $this->assertSame([], Savings::figures($this->home));
        Savings::undo($saving, $part, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $this->assertSame(4000_00, Savings::figures($this->home)[0]['held']);
        $this->assertSame($this->homeBooks('1510'), array_sum(array_column(Savings::figures($this->home), 'held')));
    }

    public function test_all_of_it_cannot_be_taken_on_a_day_before_the_last_money_went_in(): void
    {
        $saving = $this->saving('fdr', ['already_paisa' => 1000_00, 'already_on' => '2026-11-30']);
        $this->pay($saving, 500_00, ['day' => '2026-12-20']);
        // Without this the 500 put in later would be told as profit, and stay in a finished saving.
        $this->refused('later', fn () => $this->back($saving, 'all', ['day' => '2026-12-10', 'got_paisa' => 1500_00]));
        $this->assertSame([1500_00, 0], [Savings::held($saving), Savings::figures($this->home)[0]['profit']]);
        $this->back($saving, 'part', ['day' => '2026-12-10', 'principal_paisa' => 1000_00, 'got_paisa' => 1000_00]);
        $this->back($saving, 'all', ['got_paisa' => 500_00]);
        $this->assertSame([0, 0, HomeSaving::COMPLETED], [Savings::held($saving), Savings::figures($this->home)[0]['profit'], $saving->fresh('operation')->state()]);
    }

    public function test_the_sheet_of_zakat_of_a_home_counts_savings_until_the_tick_goes(): void
    {
        $this->saving('fdr', ['already_paisa' => 70000_00, 'already_on' => '2026-11-30']);
        $lines = collect(\App\Modules\Zakat\Support\BusinessBooks::lines($this->home, '2026-12-24', ['stock' => 'sell', 'dues' => 'good', 'debts' => 'now', 'nisab' => 'silver', 'rate' => 'lunar']));
        $line = $lines->where('id', 'acc:1510')->sole();
        $this->assertSame([70000_00, true, 'money'], [$line['paisa'], $line['used'], $line['group']]);
        $this->assertStringNotContainsString('zakat.', \App\Modules\Zakat\Support\Lines::label($line).\App\Modules\Zakat\Support\Lines::note($line));
    }

    public function test_the_demo_fills_itself_once(): void
    {
        \App\Modules\HomeSavings\Database\Seeders\HomeSavingsDemo::fill($this->home, $this->homeUserId);
        \App\Modules\HomeLending\Database\Seeders\HomeLendingDemo::fill($this->home, $this->homeUserId);
        $n = Voucher::query()->count();
        $this->assertCount(3, Savings::figures($this->home));
        $this->assertSame([2000_00, 6000_00], array_map(fn (array $r) => $r[0]['left'], array_values(\App\Modules\HomeLending\Support\Lending::figures($this->home))));
        \App\Modules\HomeSavings\Database\Seeders\HomeSavingsDemo::fill($this->home, $this->homeUserId);
        \App\Modules\HomeLending\Database\Seeders\HomeLendingDemo::fill($this->home, $this->homeUserId);
        $this->assertSame($n, Voucher::query()->count());
    }
}
