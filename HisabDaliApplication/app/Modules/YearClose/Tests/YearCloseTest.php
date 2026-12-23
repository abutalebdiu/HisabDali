<?php

namespace App\Modules\YearClose\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Operation;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\AiQuestions\Support\QuestionPeriods;
use App\Modules\CropCycles\Support\CropCycleSummary;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Notifications\Models\Notification;
use App\Modules\ProfitLoss\Support\ProfitPeriod;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Costing;
use App\Modules\YearClose\Models\YearClose;
use App\Modules\YearClose\Support\FiscalYear;
use App\Modules\YearClose\Support\LateEntries;
use App\Modules\YearClose\Support\YearBooks;
use App\Modules\YearClose\Support\YearCloseException;
use App\Modules\YearClose\Support\YearCloses;
use App\Modules\YearClose\Support\Years;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M13.20 Closing a fiscal year, the reports after it, opening it again, late entries, and the first month. Added by hand (batch 21). */
class YearCloseTest extends TestCase
{
    use RefreshDatabase;

    private const Y = '2025-07-01';

    private Business $business;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->clockAt('2026-08-10 12:00');
        $this->seed([UnitSeeder::class]);
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('farm');
        BusinessBooks::setUp($this->business);
    }

    // ---------------------------------------------------------------- helpers

    private function clockAt(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    private function book(string $day, string $dr, string $cr, int $paisa, array $dims = [], string $channel = Posting::ONLINE): JournalEntry
    {
        return Posting::post($this->business, $day, [$dr => ['debit' => $paisa], $cr => ['credit' => $paisa]], ['type' => 'test', 'id' => (string) Str::uuid()], dimensions: $dims, channel: $channel);
    }

    private function balance(string $code, ?string $asOf = null): int
    {
        return Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->sole()->balance($asOf);
    }

    private function id(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    /** A year with sales of 50,000 and costs of 18,000 (12,000 on a crop cycle), 3,000 taken out by the owner, and 1,000 earned in the next year. */
    private function story(): Operation
    {
        $plot = new Asset;
        $plot->forceFill(['business_id' => $this->business->id, 'asset_type' => 'land', 'code' => 'PL-001', 'name' => 'বড় ক্ষেত', 'area_dec' => '33'])->save();
        $cycle = new Operation;
        $cycle->forceFill(['business_id' => $this->business->id, 'operation_type' => 'crop_cycle', 'code' => 'CC-A', 'title' => 'বোরো', 'status' => 'active', 'starts_on' => '2025-11-01', 'asset_id' => $plot->id])->save();
        $dims = ['operation_id' => $cycle->id, 'asset_id' => $plot->id];

        $this->book('2025-07-01', '1010', '3030', 10000000);
        $this->book('2025-12-10', '5110', '1010', 1200000, $dims);
        $this->book('2026-05-20', '1010', '4010', 5000000, $dims);
        $this->book('2026-06-30', '5160', '1010', 600000);
        $this->book('2026-06-30', '3020', '1010', 300000);
        $this->book('2026-07-05', '1010', '4010', 100000);

        return $cycle;
    }

    private function close(array $data = [], string $year = self::Y): TestResponse
    {
        return $this->post(route('panel.year_close.close', $year), $data + ['profit' => '3200000', 'sure' => '1', 'seen' => ['cash_count', 'bank', 'stock', 'cheques', 'bills', 'negative']]);
    }

    private function closed(): YearClose
    {
        $this->close()->assertSessionHasNoErrors()->assertRedirect(route('panel.year_close.show', self::Y));

        return YearClose::query()->withoutGlobalScope('business')->where('state', 'closed')->sole();
    }

    private function figures(Operation $cycle): array
    {
        $b = (string) $this->business->id;

        return [
            ProfitService::totals($b, '2025-07-01', '2026-06-30'), ProfitService::sections($b, '2025-07-01', '2026-06-30'),
            ProfitService::split($b, '2025-07-01', '2026-06-30', 'operation'), ProfitService::split($b, '2025-07-01', '2026-06-30', 'plot'),
            ProfitService::totals($b, '2026-06-30', '2026-06-30'), ProfitService::totals($b, '1900-01-01', '2026-08-10'),
            Costing::cycleCost($this->business, (string) $cycle->id), CropCycleSummary::cost($cycle),
        ];
    }

    private function noRawWords(string $html): void
    {
        $text = strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html));
        $this->assertSame(0, preg_match('/\b(year_close|ledger|ui|panel|vouchers)\.[a-z_]+(\.[a-z_]+)*/', $text, $m), $m[0] ?? '');
    }

    // ---------------------------------------------------------------- closing

    public function test_closing_moves_the_result_to_the_capital_and_leaves_the_reports_alone(): void
    {
        $cycle = $this->story();
        $before = $this->figures($cycle);
        $pages = fn () => [
            $this->get(route('panel.profit_loss.index', ['period' => 'custom', 'from' => '2025-07-01', 'to' => '2026-06-30']))->assertOk()->viewData('totals'),
            $this->get(route('panel.reports.expense', ['period' => 'custom', 'from' => '2025-07-01', 'to' => '2026-06-30']))->assertOk()->viewData('total'),
        ];
        $shown = $pages();
        $this->assertSame(['income' => 5000000, 'expense' => 1800000, 'profit' => 3200000], $before[0]);

        $this->get(route('panel.year_close.index'))->assertOk()->assertSee('অর্থবছর ২০২৫-২৬')->assertSee('এখন বন্ধ করা যায়')->assertSee('অর্থবছর ২০২৬-২৭');
        $this->get(route('panel.year_close.show', self::Y))->assertOk()->assertSee('৳৩২,০০০.০০')->assertSee('রেওয়ামিল মিলেছে')->assertSee('ক্যাশ গোনা হয়নি')
            ->assertSee('৳৩,০০০.০০')->assertSee('name="profit" value="3200000"', false);
        $close = $this->closed();

        $this->assertSame([5000000, 1800000, 3200000, '2025-26'], [$close->income_paisa, $close->expense_paisa, $close->profit_paisa, $close->name]);
        $this->assertSame('2026-06-30', substr((string) DB::table('businesses')->where('id', $this->business->id)->value('lock_date'), 0, 10));
        $entry = $close->entry;
        $this->assertSame(['2026-06-30', 'year_close', 'year_close.v1', false], [$entry->entry_date->toDateString(), $entry->source_type, $entry->posting_rule, $entry->posted_late]);
        $this->assertSame(4, $entry->lines->count());
        $this->assertTrue($entry->lines->every('is_closing'));
        $this->assertSame(4, JournalLine::withoutGlobalScope('business')->where('is_closing', true)->count());

        // The accounts are at zero on the last day, the capital has the profit, what was taken out stays.
        foreach (['4010', '5110', '5160'] as $code) {
            $this->assertSame(0, $this->balance($code, '2026-06-30'), $code);
        }
        $this->assertSame([3200000, 300000, 100000], [$this->balance('3010'), $this->balance('3020'), $this->balance('4010')]);
        $this->assertSame(['income' => 100000, 'expense' => 0, 'profit' => 100000], ProfitService::totals($this->business->id, '2026-07-01', '2026-08-10'));
        foreach (['2026-06-30', '2026-08-10'] as $day) {
            $trial = LedgerReport::trialBalance($this->business, $day);
            $this->assertTrue($trial['balanced']);
        }

        // Every report of the closed year is the same as before.
        $this->assertSame($before, $this->figures($cycle));
        $this->assertSame($shown, $pages());
        $this->assertSame(1, AuditLog::query()->where('event', 'core.ledger.year.closed')->count());

        $this->get(route('panel.year_close.show', self::Y))->assertOk()->assertSee('মালিকের মূলধনে কী হয়েছে')->assertSee('৳৩২,০০০.০০')->assertDontSee('id="must-title"', false);
        $this->get(route('panel.year_close.opening', self::Y))->assertOk()->assertSee('নতুন বছরের শুরুর হিসাব')->assertSee('৳১,২৯,০০০.০০')->assertDontSee('ফসল বিক্রি');
        $this->get(route('panel.year_close.opening', [self::Y, 'print' => 1]))->assertOk()->assertSee('মিলিয়েছেন');
        $this->close()->assertSessionHasErrors('year');
        $this->assertSame(1, YearClose::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_opening_balances_agree_on_both_sides_before_and_after(): void
    {
        $this->story();
        $carry = fn () => YearBooks::carry($b = YearBooks::balances($this->business->id, '2026-06-30'), YearBooks::result($b)['profit']);
        $open = $carry();
        $this->assertSame([12900000, 12900000], [$open['debit'], $open['credit']]);
        $this->closed();
        $this->assertSame($open, $carry());
    }

    public function test_a_loss_lowers_the_capital_and_an_account_kept_by_person_closes_as_one(): void
    {
        DB::table('accounts')->where('business_id', $this->business->id)->where('code', '5110')->update(['requires_party' => true]);
        $party = new \App\Modules\Parties\Models\Party(['name' => 'রহিম']);
        $party->forceFill(['business_id' => $this->business->id])->save();
        $this->book('2025-07-01', '1010', '3010', 5000000);
        $this->book('2026-06-30', '5110', '1010', 700050, ['party_id' => $party->id]);
        $this->get(route('panel.year_close.show', self::Y))->assertOk()->assertSee('ক্ষতি')->assertSee('৳৭,০০০.৫০');
        $this->close(['profit' => '-700050'])->assertSessionHasNoErrors();
        $this->assertSame([-700050, 4299950, 0], [YearClose::query()->sole()->profit_paisa, $this->balance('3010'), $this->balance('5110')]);
    }

    public function test_what_has_to_be_right_and_what_has_to_be_ticked(): void
    {
        $this->story();
        // Not over, not a year of this business, not a day.
        $this->close([], '2026-07-01')->assertSessionHasErrors('year');
        $this->get(route('panel.year_close.show', '2026-07-01'))->assertOk()->assertSee('বছর এখনো চলছে')->assertDontSee('name="sure"', false);
        foreach (['2025-08-01', '2024-07-01', '2027-07-01', '2025-13-01'] as $bad) {
            $this->get(route('panel.year_close.show', $bad))->assertNotFound();
        }

        $this->close(['seen' => []])->assertSessionHasErrors('seen');
        $this->close(['sure' => ''])->assertSessionHasErrors('sure');
        $this->close(['profit' => '3200001'])->assertSessionHasErrors('year');

        // A shift opened on the last evening in Dhaka is of the year, one of the next morning is not.
        $store = (string) \App\Modules\Stock\Support\Stores::ensureDefault($this->business)->id;
        $outlet = (string) Str::uuid7();
        $shift = (string) Str::uuid7();
        DB::table('pos_outlets')->insert(['id' => $outlet, 'business_id' => $this->business->id, 'name' => 'কাউন্টার', 'stock_location_id' => $store, 'payment_account_id' => $this->id('1010'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pos_shifts')->insert(['id' => $shift, 'business_id' => $this->business->id, 'pos_outlet_id' => $outlet, 'payment_account_id' => $this->id('1010'), 'number' => 'SH-0001', 'status' => 'open',
            'opened_at' => Carbon::parse('2026-06-30 23:30', 'Asia/Dhaka')->utc(), 'opening_cash_paisa' => 0, 'opening_book_paisa' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->get(route('panel.year_close.show', self::Y))->assertSee('POS শিফট এখনো খোলা')->assertSee('SH-0001')->assertDontSee('name="sure"', false);
        $this->close()->assertSessionHasErrors('year');
        DB::table('pos_shifts')->where('id', $shift)->update(['opened_at' => Carbon::parse('2026-07-01 00:30', 'Asia/Dhaka')->utc()]);

        // A salary sheet nobody approved.
        DB::table('pay_runs')->insert(['id' => $run = (string) Str::uuid7(), 'business_id' => $this->business->id, 'kind' => 'salary', 'month' => '2026-06', 'state' => 'checked', 'created_at' => now(), 'updated_at' => now()]);
        $this->close()->assertSessionHasErrors('year');
        DB::table('pay_runs')->where('id', $run)->update(['state' => 'dropped']);

        $this->assertSame([0, null], [YearClose::query()->count(), DB::table('businesses')->where('id', $this->business->id)->value('lock_date')]);
        $this->closed();
    }

    public function test_the_year_before_goes_first_unless_it_had_no_income_or_expense(): void
    {
        $this->book('2025-06-30', '1010', '3030', 500000);
        $this->book('2025-08-01', '1010', '4010', 100000);
        // Money alone does not hold up the next year; both can be closed (batch 26: the older one was called empty before).
        $this->assertSame(['running', 'next', 'next'], Years::list($this->business)->pluck('state')->all());

        $old = $this->book('2025-06-29', '5160', '1010', 5000);
        $this->assertSame(['running', 'open', 'next'], Years::list($this->business)->pluck('state')->all());
        $this->close(['profit' => '95000'])->assertSessionHasErrors('year');
        $this->get(route('panel.year_close.show', self::Y))->assertSee('আগের বছর এখনো বন্ধ হয়নি');
        $this->close(['profit' => '-5000'], '2024-07-01')->assertSessionHasNoErrors();
        $this->close(['profit' => '100000'])->assertSessionHasNoErrors();
        $this->assertSame(['running', 'closed', 'closed'], Years::list($this->business->refresh())->pluck('state')->all());
        $this->assertSame(95000, $this->balance('3010'));
        $this->assertNotNull($old);
    }

    public function test_a_year_with_money_only_is_closed_with_a_result_of_zero_and_without_an_entry(): void
    {
        $this->book('2024-07-10', '1010', '3030', 500000);
        $this->book('2025-09-01', '1010', '3030', 200000);
        $this->book('2026-07-05', '1010', '4010', 100000);
        $entries = JournalEntry::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count();
        $this->assertSame(['running', 'next', 'next'], Years::list($this->business)->pluck('state')->all());

        $this->get(route('panel.year_close.show', self::Y))->assertOk()->assertSee(__('year_close.capital_box.zero'))->assertDontSee(__('year_close.result.empty'))->assertSee('name="sure"', false);
        $this->close(['profit' => '0'])->assertSessionHasNoErrors();

        $row = YearClose::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->sole();
        $this->assertSame([0, 0, 0, null], [$row->income_paisa, $row->expense_paisa, $row->profit_paisa, $row->entry_id]);
        $this->assertSame($entries, JournalEntry::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('2026-06-30', substr((string) $this->business->refresh()->lock_date, 0, 10));
        $this->assertSame(['running', 'closed', 'empty'], Years::list($this->business)->pluck('state')->all());
        $this->get(route('panel.year_close.show', self::Y))->assertOk();
        $this->get(route('panel.year_close.show', '2024-07-01'))->assertOk()->assertSee(__('year_close.result.empty'))->assertDontSee('name="sure"', false);
        $this->close(['profit' => '0'], '2024-07-01')->assertSessionHasErrors('year');

        // Opened again: no entry to take back, and it can be closed once more.
        $this->post(route('panel.year_close.reopen', self::Y), ['reason' => 'একটি খরচ লেখা বাকি ছিল'])->assertSessionHasNoErrors();
        $this->assertNull($this->business->refresh()->lock_date);
        $this->book('2026-01-05', '5160', '1010', 5000);
        $this->close(['profit' => '-5000'])->assertSessionHasNoErrors();
        $this->assertSame(-5000, $this->balance('3010'));
    }

    public function test_a_year_without_a_single_entry_has_nothing_to_close(): void
    {
        $this->book('2024-07-10', '1010', '3030', 500000);
        $this->assertSame(['running', 'empty', 'next'], Years::list($this->business)->pluck('state')->all());
        $this->get(route('panel.year_close.show', self::Y))->assertOk()->assertSee(__('year_close.result.empty'))->assertDontSee('name="sure"', false);
        $this->close(['profit' => '0'])->assertSessionHasErrors(['year' => __('year_close.errors.nothing')]);
        $this->assertSame(0, YearClose::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    // ---------------------------------------------------------------- the closed year

    public function test_nothing_can_be_written_on_a_day_of_a_closed_year(): void
    {
        $this->story();
        $this->closed();
        $count = [Voucher::withoutGlobalScopes()->count(), JournalEntry::withoutGlobalScopes()->count()];
        $said = 'পর্যন্ত হিসাব বন্ধ';
        $day = '2026-06-30';
        $line = fn (string $code) => ['lines' => [['account_id' => $this->id($code), 'amount' => '১০০']], 'payments' => [['account_id' => $this->id('1010'), 'amount' => '100']]];

        $tries = [
            [route('panel.expenses.store'), ['voucher_date' => $day] + $line('5160')],
            [route('panel.incomes.store'), ['voucher_date' => $day] + $line('4090')],
            [route('panel.transfers.store'), ['token' => (string) Str::uuid(), 'voucher_date' => $day, 'from_account_id' => $this->id('1010'), 'to_account_id' => $this->id('1030'), 'amount' => '100']],
            [route('panel.owner_money.store'), ['token' => (string) Str::uuid(), 'direction' => 'in', 'voucher_date' => $day, 'account_id' => $this->id('1010'), 'amount' => '100']],
            [route('panel.journal.store'), ['token' => (string) Str::uuid(), 'entry_date' => $day, 'memo' => 'পুরনো দিনের এন্ট্রি', 'lines' => [['account_id' => $this->id('1010'), 'debit' => '100', 'credit' => ''], ['account_id' => $this->id('3010'), 'debit' => '', 'credit' => '100']]]],
        ];

        foreach ($tries as [$url, $data]) {
            $response = $this->from(route('panel.year_close.index'))->post($url, $data)->assertRedirect();
            $all = json_encode([session('error'), session('errors')?->getBag('default')->all()], JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString($said, (string) $all, $url.' '.$response->getStatusCode());
        }

        $this->assertSame($count, [Voucher::withoutGlobalScopes()->count(), JournalEntry::withoutGlobalScopes()->count()]);
        // The next day is open.
        $this->post(route('panel.expenses.store'), ['voucher_date' => '2026-07-01'] + $line('5160'))->assertSessionHasNoErrors();
        $this->assertSame($count[0] + 1, Voucher::withoutGlobalScopes()->count());

        // Goods moved from store to store write no entry, but the day is closed for them too; a phone's paper is taken.
        try {
            \App\Modules\Stock\Support\Adjustments::create($this->business->refresh(), 'transfer', ['item_id' => (string) Str::uuid(), 'store_id' => (string) Str::uuid(), 'to_store_id' => (string) Str::uuid(), 'qty' => '1', 'unit_id' => null, 'date' => $day]);
            $this->fail('moved in a closed year');
        } catch (\App\Modules\Ledger\Support\PostingException $e) {
            $this->assertSame('৩০-০৬-২০২৬ পর্যন্ত হিসাব বন্ধ। এর পরের কোনো তারিখ দিন।', $e->message());
        }
        Posting::assertOpen($this->business, $day, Posting::SYNC);

        // Nor can the lock be moved back, or the entry be cancelled from the journal.
        foreach (['2026-05-31', null] as $date) {
            try {
                $this->business->refresh()->forceFill(['lock_date' => $date])->save();
                $this->fail('the lock went back');
            } catch (YearCloseException $e) {
                $this->assertSame('lock', $e->reason);
                $this->assertStringContainsString('৩০-০৬-২০২৬', $e->userMessage());
            }
        }
        $this->business->refresh()->forceFill(['lock_date' => '2026-07-31'])->save();
        $entry = YearClose::query()->sole()->entry_id;
        $this->post(route('panel.journal.reverse', $entry), ['reason' => 'বছর শেষের এন্ট্রি মুছতে চাই'])->assertSessionHas('error');
        $this->assertFalse(JournalEntry::withoutGlobalScopes()->where('reverses_entry_id', $entry)->exists());
    }

    public function test_opening_again_and_closing_once_more(): void
    {
        $cycle = $this->story();
        $first = $this->closed();
        $this->post(route('panel.year_close.reopen', self::Y), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.year_close.reopen', self::Y), ['reason' => 'একটি বিদ্যুৎ বিল বাদ পড়েছিল'])->assertSessionHasNoErrors()->assertSessionHas('success');

        $first->refresh();
        $this->assertSame(['reopened', 'একটি বিদ্যুৎ বিল বাদ পড়েছিল', (string) $this->user->id], [$first->state, $first->reopen_reason, (string) $first->reopened_by]);
        $back = JournalEntry::withoutGlobalScopes()->with('lines')->findOrFail($first->reversal_entry_id);
        $this->assertSame(['2026-06-30', false, true], [$back->entry_date->toDateString(), $back->posted_late, $back->lines->every('is_closing')]);
        $this->assertNull($this->business->refresh()->getAttribute('lock_date'));
        $this->assertSame([5000000, 0], [$this->balance('4010', '2026-06-30'), $this->balance('3010')]);
        $this->assertSame(3200000, ProfitService::totals($this->business->id, '2025-07-01', '2026-06-30')['profit']);
        $this->assertSame(1, AuditLog::query()->where('event', 'core.ledger.year.reopened')->count());

        $this->book('2026-06-15', '5160', '1010', 200000, ['operation_id' => $cycle->id]);
        $this->close()->assertSessionHasErrors('year');
        $this->close(['profit' => '3000000'])->assertSessionHasNoErrors();
        $this->assertSame([2, 1], [YearClose::query()->count(), YearClose::query()->where('state', 'closed')->count()]);
        $this->assertSame([3000000, 0, 0], [$this->balance('3010'), $this->balance('5160', '2026-06-30'), $this->balance('4010', '2026-06-30')]);
        $this->assertSame(3000000, ProfitService::totals($this->business->id, '2025-07-01', '2026-06-30')['profit']);
        $this->get(route('panel.year_close.show', self::Y))->assertOk()->assertSee('একটি বিদ্যুৎ বিল বাদ পড়েছিল');
        $this->get(route('panel.year_close.index'))->assertOk()->assertSee('আবার খোলা হয়েছিল');

        // A year on: the older one waits until the later one is open.
        $this->clockAt('2027-07-20 09:00');
        $this->close(['profit' => '100000'], '2026-07-01')->assertSessionHasNoErrors();
        $this->post(route('panel.year_close.reopen', self::Y), ['reason' => 'পুরনো বছরের একটি ভুল'])->assertSessionHasErrors('year');
        $this->get(route('panel.year_close.show', self::Y))->assertSee('শুধু সবশেষে বন্ধ করা বছর');
        $this->post(route('panel.year_close.reopen', '2026-07-01'), ['reason' => 'পরের বছরের একটি ভুল'])->assertSessionHasNoErrors();
        $this->assertSame('2026-06-30', substr((string) $this->business->refresh()->getAttribute('lock_date'), 0, 10));
    }

    public function test_a_lock_set_by_hand_before_does_not_stand_in_the_way(): void
    {
        $this->story();
        $this->business->refresh()->forceFill(['lock_date' => '2026-07-31'])->save();
        $close = $this->closed();
        $this->assertSame(['2026-06-30', '2026-07-31'], [$close->entry->entry_date->toDateString(), substr((string) $this->business->refresh()->getAttribute('lock_date'), 0, 10)]);
        $this->post(route('panel.year_close.reopen', self::Y), ['reason' => 'আবার দেখা দরকার আছে'])->assertSessionHasNoErrors();
        $this->assertNull($this->business->refresh()->getAttribute('lock_date'));
        $this->assertSame(0, $this->balance('3010'));
    }

    // ---------------------------------------------------------------- late entries

    public function test_entries_that_came_late_are_shown_told_once_a_day_and_marked(): void
    {
        $this->story();
        $this->closed();
        $this->clockAt('2026-08-11 08:00');
        $late = $this->book('2026-06-28', '5160', '1010', 4000, [], Posting::SYNC);
        $this->assertSame(['2026-07-01', true, '2026-06-28'], [$late->entry_date->toDateString(), $late->posted_late, $late->written_on->toDateString()]);
        // Written on a day of the new year, late for no year that is closed.
        $year = FiscalYear::of(self::Y, $this->business);
        $this->assertSame(['all' => 1, 'unseen' => 1], LateEntries::counts($this->business->id, $year));

        $heard = fn () => Notification::query()->where('user_id', $this->user->id)->where('type', 'year_close.late')->where('channel', 'in_app')->count();
        $this->assertSame([1, 1], [LateEntries::run(), $heard()]);
        $this->assertSame([0, 1], [LateEntries::run(), $heard()]);
        // The next day nothing new came; then a sale of the closed year is cancelled.
        $this->clockAt('2026-08-12 09:15');
        $this->assertSame(0, LateEntries::run());
        $sale = JournalEntry::withoutGlobalScopes()->where('entry_date', '2026-05-20')->sole();
        $gone = Posting::reverse($sale, 'ভুল দাম লেখা হয়েছিল');
        $this->assertSame(['2026-07-01', '2026-05-20'], [$gone->entry_date->toDateString(), $gone->written_on->toDateString()]);
        $this->clockAt('2026-08-13 09:15');
        $this->assertSame([1, 2], [LateEntries::run(), $heard()]);

        $this->get(route('panel.year_close.show', self::Y))->assertOk()->assertSee('২টি দেখা বাকি')->assertSee('লেখা ২৮-০৬-২০২৬')->assertSee('হিসাবে উঠেছে ০১-০৭-২০২৬');
        $this->post(route('panel.year_close.seen', self::Y), ['entry' => $late->id])->assertRedirect(route('panel.year_close.show', self::Y).'#late');
        $this->post(route('panel.year_close.seen', self::Y), ['entry' => $late->id]);
        $this->assertSame([['all' => 2, 'unseen' => 1], 1], [LateEntries::counts($this->business->id, $year), DB::table('year_late_seen')->count()]);
        $this->post(route('panel.year_close.seen', self::Y))->assertSessionHas('success');
        $this->assertSame(0, LateEntries::counts($this->business->id, $year)['unseen']);
        // The closed year itself did not change.
        $this->assertSame(3200000, ProfitService::totals($this->business->id, '2025-07-01', '2026-06-30')['profit']);
    }

    // ---------------------------------------------------------------- who may what

    public function test_permissions_and_the_books_of_others(): void
    {
        $this->story();
        $this->book('2026-06-28', '5160', '1010', 4000);
        $mine = $this->closed2(3196000);
        $late = $this->book('2026-06-29', '5160', '1010', 100, [], Posting::SYNC);
        $owner = $this->business;

        $this->signInStaff($owner, 'manager');
        $this->get(route('panel.year_close.index'))->assertOk()->assertDontSee('id="month"', false);
        $this->get(route('panel.year_close.show', self::Y))->assertOk()->assertDontSee('name="reason"', false);
        $this->post(route('panel.year_close.reopen', self::Y), ['reason' => 'ম্যানেজার খুলতে চায়'])->assertForbidden();
        $this->close()->assertForbidden();
        $this->put(route('panel.year_close.month'), ['month' => '4'])->assertForbidden();
        $this->post(route('panel.year_close.seen', self::Y))->assertForbidden();
        $this->signInStaff($owner, 'data_entry');
        $this->get(route('panel.year_close.index'))->assertForbidden();

        // Another owner has other years, and cannot touch this one's entries.
        ['business' => $other] = $this->signInOwner('retail');
        $this->get(route('panel.year_close.show', self::Y))->assertNotFound();
        $this->get(route('panel.year_close.show', '2026-07-01'))->assertOk()->assertDontSee('৳৩১,৯৬০.০০');
        $this->post(route('panel.year_close.seen', '2026-07-01'), ['entry' => $late->id]);
        $this->assertSame(0, DB::table('year_late_seen')->count());
        $this->assertSame('closed', $mine->refresh()->state);
        $this->assertNull($other->refresh()->getAttribute('lock_date'));
    }

    private function closed2(int $profit): YearClose
    {
        $this->close(['profit' => (string) $profit])->assertSessionHasNoErrors();

        return YearClose::query()->sole();
    }

    // ---------------------------------------------------------------- the first month

    public function test_the_first_month_is_followed_everywhere(): void
    {
        $at = fn (string $key) => QuestionPeriods::range($key, CarbonImmutable::parse('2026-08-10', 'Asia/Dhaka'));
        $this->assertSame(['2026-07-01', '2026-07-01', '2026-07-01', ['2025-07-01', '2026-06-30']], [LedgerReport::fiscalYearStart(), ProfitPeriod::fyStart('2027-06-30'), ReportPeriod::make('this_fy')->from->toDateString(), $at('last_fy')]);

        $this->put(route('panel.year_close.month'), ['month' => '13'])->assertSessionHasErrors('month');
        $this->put(route('panel.year_close.month'), ['month' => '৩'])->assertSessionHasNoErrors();
        $this->assertSame(3, FiscalYear::month($this->business->refresh()));
        $this->openBusinessAs($this->user, $this->business);
        $this->assertSame(['2026-03-01', '2026-03-01', '2026-03-01', '2026-03-01', ['2025-03-01', '2026-02-28'], ['2026-03-01', '2026-08-10']],
            [LedgerReport::fiscalYearStart(), ProfitPeriod::fyStart('2027-02-28'), ProfitPeriod::resolve('this_fy')['from'], ReportPeriod::make('this_fy')->from->toDateString(), $at('last_fy'), $at('this_fy')]);
        // Leap years: 29 February is the last day of a year from March.
        $this->assertSame(['name' => '2027-28', 'starts_on' => '2027-03-01', 'ends_on' => '2028-02-29'], FiscalYear::of('2028-02-29', $this->business));
        $this->assertSame(['name' => '2028-29', 'starts_on' => '2028-03-01', 'ends_on' => '2029-02-28'], FiscalYear::of('2028-03-01', $this->business));
        // Without an open business the setting of the software counts.
        $this->freshAccess();
        $this->assertSame('2026-07-01', LedgerReport::fiscalYearStart('2026-08-10'));
        $this->assertSame('2026-03-01', LedgerReport::fiscalYearStart('2026-08-10', $this->business));

        $this->put(route('panel.year_close.month'), ['month' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['name' => '2025', 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31'], FiscalYear::of('2025-12-31', $this->business->refresh()));
        $this->book('2025-12-31', '1010', '4010', 100000);
        $this->get(route('panel.year_close.index'))->assertOk()->assertSee('অর্থবছর ২০২৫')->assertSee('৩১-১২-২০২৫');
        $this->close(['profit' => '100000'], '2025-01-01')->assertSessionHasNoErrors();
        $this->put(route('panel.year_close.month'), ['month' => '7'])->assertSessionHasErrors('month');
        $this->get(route('panel.year_close.index'))->assertSee('তাই মাস বদলানো যায় না');
        $this->assertSame(1, FiscalYear::month($this->business->refresh()));
    }

    // ---------------------------------------------------------------- pages

    public function test_every_page_in_english(): void
    {
        $en = fn (string $url) => $this->withSession(['locale' => 'en'])->get($url)->assertOk();
        // Empty books first.
        $this->noRawWords($en(route('panel.year_close.index'))->getContent());
        $this->noRawWords($en(route('panel.year_close.show', '2026-07-01'))->getContent());

        $this->story();
        // Every warning at once.
        $this->book('2026-06-01', '1010', '1030', 999);
        $this->book('2026-06-01', '1200', '3030', 5000);
        $urls = [route('panel.year_close.index'), route('panel.year_close.show', self::Y), route('panel.year_close.opening', self::Y), route('panel.year_close.opening', [self::Y, 'print' => 1])];
        foreach ($urls as $url) {
            $this->noRawWords($en($url)->getContent());
        }
        $en($urls[1])->assertSee('The trial balance is equal')->assertSee('A money account was below zero');

        $this->closed();
        $this->book('2026-06-28', '5160', '1010', 4000, [], Posting::SYNC);
        foreach ([...$urls, route('panel.journal.show', YearClose::query()->sole()->entry_id)] as $url) {
            $this->noRawWords($en($url)->getContent());
        }
        $en($urls[1])->assertSee('Entries that came late')->assertSee('Written for 28-06-2026');
        $this->post(route('panel.year_close.reopen', self::Y), ['reason' => 'one bill was missing here']);
        $en($urls[1])->assertSee('Opened again on 10-08-2026');

        $bn = (array) __('year_close', [], 'bn');
        $enWords = (array) __('year_close', [], 'en');
        $this->assertSame(array_keys(\Illuminate\Support\Arr::dot($bn)), array_keys(\Illuminate\Support\Arr::dot($enWords)));
    }
}
