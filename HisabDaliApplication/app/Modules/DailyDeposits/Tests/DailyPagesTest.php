<?php

namespace App\Modules\DailyDeposits\Tests;

use App\Modules\DailyDeposits\Database\Seeders\DailyDepositDemoSeeder;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\DepositSms;
use App\Modules\DailyDeposits\Support\Targets;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Drivers\Support\Duties;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M38 Every page in Bangla and in English with no missing words, without data, and as fast for many drivers as for few. Added by hand (batch 21). */
class DailyPagesTest extends TestCase
{
    use DailyTestSetup, RefreshDatabase;

    public function test_every_page_in_both_languages(): void
    {
        $this->clockAt(self::DAY.' 09:00');
        [, $business] = $this->owner();
        $this->pages([route('panel.daily_deposits.index'), route('panel.daily_targets.index'), route('panel.daily_deposits.settings'), route('panel.daily_arrears.index'), route('panel.daily_arrears.index', ['print' => 1]), route('panel.daily_backdated.index'), route('panel.daily_backdated.index', ['print' => 1])]);

        $driver = $this->driver($business, 'Rahim', '+8801711000001');
        $duty = $this->duty($business, $this->vehicle($business, 'Dhaka Metro Tha 11-1111'), $driver);
        $night = $this->duty($business, $this->vehicle($business, 'Dhaka Metro Tha 11-2222'), $this->driver($business, 'Karim'), ['shift' => 'night']);
        $open = $this->duty($business, $this->vehicle($business, 'Dhaka Metro Tha 11-3333', 'truck'), $this->driver($business, 'Jabbar'));
        $this->target($business, $duty, 700);
        $this->target($business, $duty, 800, '2026-12-28', ['weekdays' => ['sat', 'sun']]);
        $this->target($business, $night, null, self::DAY, ['mode' => 'variable']);
        $deposit = $this->pay($this->row($business, self::DAY, $driver), '900');
        $gone = $this->pay($this->row($business, self::DAY, $night->driver), '100');
        $this->post(route('panel.daily_deposits.reverse', $gone), ['reason' => 'written for the wrong one'])->assertSessionHasNoErrors();
        $row = $this->row($business, self::DAY, $night->driver);
        $this->post(route('panel.daily_deposits.stood', $row), ['rows' => [(string) $row->id => ['reason' => 'no_fuel']]])->assertSessionHasNoErrors();

        $this->pages([
            route('panel.daily_deposits.index'), route('panel.daily_deposits.index', ['day' => '2026-12-22']), route('panel.daily_deposits.index', ['day' => '2025-01-01']), route('panel.daily_deposits.index', ['day' => 'x']),
            route('panel.daily_deposits.show', $deposit), route('panel.daily_deposits.show', $gone), route('panel.daily_deposits.driver', $driver), route('panel.daily_deposits.driver', $night->driver), route('panel.daily_deposits.driver', [$driver, 'month' => '2026-11']),
            route('panel.daily_arrears.index'), route('panel.daily_arrears.index', ['show' => 'owes']), route('panel.daily_arrears.index', ['show' => 'nothing', 'q' => 'x']), route('panel.daily_arrears.index', ['print' => 1, 'day' => '2026-12-22']),
            route('panel.daily_targets.index'), route('panel.daily_targets.index', ['kind' => 'cng']), route('panel.daily_targets.create', ['duty' => $open->id]),
            ...Targets::query((string) $business->id)->get()->map(fn ($t) => route('panel.daily_targets.show', $t))->all(), route('panel.home'),
        ]);
    }

    public function test_the_pages_of_batch_22_with_everything_on_them(): void
    {
        $this->clockAt(self::DAY.' 09:00');
        [, $business] = $this->owner();
        $driver = $this->driver($business, 'Rahim', '+8801711000001');
        $duty = $this->duty($business, $this->vehicle($business, 'Dhaka Metro Tha 11-1111'), $driver);
        $this->target($business, $duty, 700);
        $this->clockAt('2026-12-26 12:00');
        DayBook::run();
        $late = ['late_reason' => 'no net at night'];
        $row = $this->row($business);
        $deposit = $this->pay($row, '300');
        $this->post(route('panel.daily_deposits.change', $this->row($business, '2026-12-24')), $late + ['rows' => [(string) $this->row($business, '2026-12-24')->id => ['due' => '500']]])->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '100', ['for' => (string) $row->id, 'let_day' => self::DAY, 'let_late' => 'no net at night', 'why' => 'rain all day']))->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('write_off', '200', ['why' => 'will not come']))->assertSessionHasNoErrors();
        DB::table('daily_deposits')->update(['late_reason' => 'no net at night']);
        $this->pages([
            route('panel.daily_deposits.index'), route('panel.daily_deposits.index', ['day' => self::DAY]), route('panel.daily_deposits.index', ['day' => '2026-12-24']), route('panel.daily_deposits.driver', $driver), route('panel.daily_deposits.driver', [$driver, 'let' => $this->row($business, '2026-12-25')->id]),
            route('panel.daily_deposits.show', $deposit), route('panel.daily_deposits.receipt', $deposit), route('panel.daily_arrears.index'), route('panel.daily_arrears.index', ['day' => self::DAY]), route('panel.daily_arrears.index', ['print' => 1]),
            route('panel.daily_backdated.index'), route('panel.daily_backdated.index', ['print' => 1]),
        ]);
    }

    /** @param list<string> $urls */
    private function pages(array $urls): void
    {
        foreach (['bn', 'en'] as $lang) {
            foreach ($urls as $url) {
                $page = $this->withSession(['locale' => $lang])->get($url)->assertOk()->assertDontSee('+8801711000001')->assertDontSee('01711000001');
                $html = preg_replace(['/<script.*?<\/script>/s', '/(href|action|formaction)="[^"]*"/'], '', (string) $page->getContent());
                $this->assertDoesNotMatchRegularExpression('/(daily_deposits|daily_targets|daily_arrears|daily_backdated|vehicles|ui)\.[a-z_]+/', $html, $lang.' '.$url);

                $this->assertDoesNotMatchRegularExpression('/@(if|elseif|else|endif|include|foreach|endforeach|class)\b/', $html, $lang.' '.$url);

                if ($lang === 'en' && preg_match('/<main.*?<\/main>/s', $html, $main) === 1) {
                    // But for the name of the shop and the SMS, which is in the language of its papers.
                    $left = str_replace([e(DepositSms::example(CurrentBusiness::get())['text']), '৳', 'পরীক্ষার দোকান', '০-৯'], '', $main[0]);
                    $this->assertSame([], preg_match_all('/.{0,40}[\x{0980}-\x{09FF}]+.{0,40}/u', $left, $found) > 0 ? $found[0] : [], $url);
                }
            }
        }
    }

    public function test_many_drivers_take_no_more_queries_than_few(): void
    {
        $this->clockAt(self::DAY.' 09:00');
        [, $business] = $this->owner();
        $n = 0;
        $add = function (int $count) use ($business, &$n) {
            for ($i = 0; $i < $count; $i++, $n++) {
                $driver = $this->driver($business, 'চালক '.chr(65 + $n % 26));
                $this->target($business, $this->duty($business, $this->vehicle($business, 'ঢাকা থ ১১-'.(1000 + $n)), $driver), 700);
                $this->pay($this->row($business, self::DAY, $driver), '700');
            }
        };
        $count = function () {
            $sums = [];

            foreach (['panel.daily_deposits.index', 'panel.daily_targets.index', 'panel.daily_arrears.index'] as $route) {
                $this->get(route($route))->assertOk();
                DB::enableQueryLog();
                DB::flushQueryLog();
                $this->get(route($route))->assertOk();
                $sums[] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }

            return $sums;
        };

        $add(2);
        $few = $count();
        $add(6);
        $many = $count();
        $this->assertEqualsWithDelta($few[0], $many[0], 1);
        $this->assertEqualsWithDelta($few[1], $many[1], 1);
        $this->assertEqualsWithDelta($few[2], $many[2], 1);
    }

    public function test_the_list_warns_about_papers_and_still_takes_money(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $words = Duties::warnings($duty->vehicle, $driver, self::DAY);
        $page = $this->get(route('panel.daily_deposits.index'))->assertOk();

        foreach ($words as $word) {
            $page->assertSee($word);
        }

        $this->pay($this->row($business), '700');
        $this->assertSame(0, $this->owes($business, $driver));
    }

    public function test_the_demo_data_can_be_made_twice(): void
    {
        $this->clockAt(self::DAY.' 21:00');
        [, $business] = $this->owner();

        foreach (['cng', 'cng', 'auto', 'truck'] as $i => $kind) {
            $this->duty($business, $this->vehicle($business, 'ঢাকা থ ১১-111'.$i, $kind), $this->driver($business, 'চালক '.chr(65 + $i)));
        }

        DailyDepositDemoSeeder::fill($business);
        $made = DB::table('vouchers')->where('business_id', $business->id)->count();
        $this->assertGreaterThan(40, $made);
        $this->assertSame([8, 4], [DB::table('daily_deposit_days')->distinct()->count('day'), Targets::query((string) $business->id)->count()]);
        DailyDepositDemoSeeder::fill($business->fresh());
        $this->assertSame($made, DB::table('vouchers')->where('business_id', $business->id)->count());
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $business->id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('চালক A');
        // The copy of the business has the deposits, without the keys of the forms.
        $set = collect(ExportSets::business($business)['sets'])->firstWhere('key', 'daily_deposits');
        $this->assertSame(['form_key'], $set['drop']);
    }
}
