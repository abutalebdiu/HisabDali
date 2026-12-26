<?php

namespace App\Modules\DriverLedger\Tests;

use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\DriverLedger\Support\DriverBook;
use App\Modules\DriverLedger\Support\DriverNotes;
use App\Modules\DriverLedger\Support\DriverViews;
use App\Modules\DriverLedger\Support\LedgerReports;
use App\Modules\DriverLedger\Support\OwnBook;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\VehicleIncidents\Support\IncidentMoney;
use App\Modules\VehicleIncidents\Support\Incidents;
use App\Support\Access\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M38.06 Every page, paper and file in Bangla and in English with no missing words, without data, by right, and as fast for many drivers as for few. Added by hand (batch 24). */
class LedgerPagesTest extends TestCase
{
    use DriverLedgerTestSetup;
    use RefreshDatabase;

    /** @param list<string> $urls */
    private function pages(array $urls): void
    {
        foreach (['bn', 'en'] as $lang) {
            foreach ($urls as $url) {
                $page = $this->withSession(['locale' => $lang])->get($url)->assertOk()->assertDontSee('+8801712000001')->assertDontSee('01712000001');
                $html = preg_replace(['/<script.*?<\/script>/s', '/(href|action|formaction)="[^"]*"/'], '', (string) $page->getContent());
                $this->assertDoesNotMatchRegularExpression('/(driver_ledger|driver_account|daily_deposits|daily_arrears|vouchers|vehicle_incidents|reports|ui)\.[a-z_]+/', $html, $lang.' '.$url);
                $this->assertDoesNotMatchRegularExpression('/@(if|elseif|else|endif|include|foreach|endforeach|class|php)\b/', $html, $lang.' '.$url);

                if ($lang === 'en' && preg_match('/<main.*?<\/main>/s', $html, $found) === 1) {
                    $left = str_replace(['৳', 'পরীক্ষার দোকান'], '', $found[0]);
                    $this->assertSame([], preg_match_all('/.{0,40}[\x{0980}-\x{09FF}]+.{0,40}/u', $left, $words) > 0 ? $words[0] : [], $url);
                }
            }
        }
    }

    public function test_the_pages_without_data(): void
    {
        $this->clockAt(self::DAY.' 09:00');
        [, $business] = $this->owner();
        $this->pages([route('panel.driver_ledger.index'), route('panel.driver_ledger.index', ['show' => 'old']), route('panel.driver_ledger.show', $this->driver($business, 'Rahim'))]);
        $this->pages([route('account.driver_accounts.index')]);
    }

    public function test_every_page_with_everything_on_it(): void
    {
        $this->clockAt('2026-12-15 09:00');
        [$owner, $business] = $this->owner();
        $owner->forceFill(['name' => 'Owner'])->save();
        $driver = $this->driver($business, 'Rahim', self::MOBILE);
        $duty = $this->duty($business, $this->vehicle($business, 'DHAKA 11-1111'), $driver, ['shift' => 'night', 'starts_at' => '18:00', 'ends_at' => '06:00']);
        $this->target($business, $duty, 700, '2026-12-15');
        $this->days($business, '2026-12-15');
        $wrong = $this->oldMoney($business, $driver, 90, self::DAY);
        Deposits::reverse($business->fresh(), $wrong, 'wrong name here', (string) $owner->id);
        $this->pay($this->row($business), '300');
        $this->letOff($business, $driver, 50);
        $this->letOff($business, $driver, 60, 'write_off', (string) $this->row($business, '2026-12-20')->id);
        $rahim = $this->account(name: 'Rahim');

        // Off, waiting, to confirm, on.
        $view = DriverViews::open($driver, (string) $owner->id);
        $this->pages([route('panel.driver_ledger.show', $driver), route('panel.driver_ledger.index')]);
        $this->at($rahim)->pages([route('account.driver_accounts.index')]);
        DriverViews::answer($rahim, (string) $view->id, true);
        $this->pages([route('account.driver_accounts.index')]);
        $this->flushSession();
        $this->asMember($owner, $business);
        $this->pages([route('panel.driver_ledger.show', $driver)]);
        $view = DriverViews::confirm($driver, (string) $view->id, (string) $owner->id)->fresh();
        $note = DriverNotes::write($view, $rahim, self::DAY, 'paid 700 that day', (string) Str::uuid());
        $this->pages([route('panel.driver_ledger.index'), route('panel.driver_ledger.show', $driver)]);
        DriverNotes::answer($note, 'put right', (string) $owner->id);

        $span = ['from' => '2026-12-01', 'to' => self::DAY];
        $this->pages([route('panel.driver_ledger.show', [$driver] + $span), route('panel.driver_ledger.show', [$driver] + $span + ['print' => 'a4']), route('panel.driver_ledger.show', [$driver] + $span + ['print' => 'thermal80']),
            route('panel.driver_ledger.index', ['show' => 'owes', 'q' => 'rahim']), route('panel.driver_ledger.index', ['export' => 'pdf'])]);
        $this->withSession(['locale' => 'bn']);
        $this->get(route('panel.driver_ledger.show', $driver))->assertSee('১ টি লেখা')->assertSee('৭০০');

        foreach (['panel.drivers.show', 'panel.daily_deposits.driver'] as $page) {
            $this->get(route($page, $driver))->assertOk()->assertSee(route('panel.driver_ledger.show', $driver));
        }

        $this->at($rahim)->pages([route('account.driver_accounts.index'), route('account.driver_accounts.show', $view->id)]);
        $this->get(route('account.home'))->assertOk()->assertSee(route('account.driver_accounts.index'));
    }

    public function test_the_files_have_the_same_sums(): void
    {
        [, $business, $driver] = $this->ready();
        $this->oldMoney($business, $driver, 1000, self::DAY);
        $this->withSession(['locale' => 'en']);

        $csv = (string) $this->get(route('panel.driver_ledger.show', [$driver, 'from' => self::DAY, 'to' => self::DAY, 'export' => 'csv']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/"Paid in",.*1000\.00,-300\.00/', $csv);
        $dues = (string) $this->get(route('panel.driver_ledger.index', ['export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString('-300', $dues);
        $this->get(route('panel.driver_ledger.index', ['export' => 'xlsx']))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        // The statement is no page of the list of reports; the dues are.
        $this->assertSame([], array_filter(ReportRegistry::errors(), fn ($e) => str_contains(json_encode($e), 'transport.collection')));
        $this->get(route('panel.reports.index'))->assertOk()->assertSee(route('panel.driver_ledger.index'));
        $this->assertNotNull(ReportRegistry::find(LedgerReports::BOOK));
    }

    public function test_the_span_of_the_address_is_made_right(): void
    {
        $this->clockAt(self::DAY.' 09:00');
        $this->assertSame(['2026-10-01', self::DAY], LedgerReports::span(null, null));
        $this->assertSame(['2026-12-01', '2026-12-10'], LedgerReports::span('২০২৬-১২-১০', '২০২৬-১২-০১'));
        $this->assertSame(['2026-12-20', self::DAY], LedgerReports::span('2026-12-20', '2030-01-01'));
        $this->assertSame([self::DAY, self::DAY], LedgerReports::span('2030-01-01', '2031-01-01'));
        $this->assertSame(['2021-12-23', self::DAY], LedgerReports::span('1999-01-01', self::DAY));
        $this->assertSame(['2026-10-01', self::DAY], LedgerReports::span('2026-02-31', ['x']));
    }

    public function test_the_part_of_an_accident_is_in_the_book_and_on_his_page_without_the_reason(): void
    {
        [$owner, $business, $driver, $duty] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);
        $incident = Incidents::create($business, ['kind' => 'accident', 'day' => self::DAY, 'at' => '08:00', 'asset_id' => (string) $duty->asset_id, 'driver' => (string) $driver->id, 'place' => 'গোপন জায়গা', 'story' => 'গোপন কথা', 'other_side' => null, 'hurt' => false, 'police_no' => 'GD-998877', 'expected_paisa' => null, 'deadline_on' => null, 'insurance' => 'none', 'form_key' => (string) Str::uuid()], (string) $owner->id);
        IncidentMoney::cost($incident, ['amount' => 300000, 'day' => self::DAY, 'pay' => 'now', 'account_id' => (string) Deposits::accounts((string) $business->id)->first()->id, 'party_id' => null, 'what' => 'repair', 'note' => null, 'key' => (string) Str::uuid()], (string) $owner->id);
        IncidentMoney::share($incident->fresh(), ['amount' => 120000, 'day' => self::DAY, 'note' => 'বেপরোয়া চালিয়েছে', 'key' => (string) Str::uuid()], (string) $owner->id);

        $book = DriverBook::statement($business->fresh(), $driver->party, self::DAY, self::DAY);
        $this->assertSame([70000, 120000, 190000], [$book['sums']['due'], $book['sums']['share'], $book['closing']]);
        $html = (string) $this->at($rahim)->get(route('account.driver_accounts.show', $view->id))->assertOk()->assertSee(__('driver_account.shares'))->assertSee('১,২০০')->getContent();

        foreach (['বেপরোয়া', 'গোপন জায়গা', 'গোপন কথা', '998877', '৯৯৮৮৭৭', '৩,০০০'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, $secret);
        }
    }

    public function test_advances_and_salary_stand_apart_and_only_for_who_may_see_them(): void
    {
        [$owner, $business, $driver] = $this->ready();
        $cash = Deposits::accounts((string) $business->id)->first();
        StaffCash::advance($business, ['party_id' => (string) $driver->party_id, 'amount_paisa' => 34500, 'from_account_id' => (string) $cash->id, 'given_on' => self::DAY, 'purpose' => 'তেল কেনা'], (string) $owner->id);
        $this->assertSame(['advance' => 34500, 'wages' => 0], DriverBook::apart((string) $business->id, (string) $driver->party_id));
        $this->assertSame(70000, DriverBook::statement($business->fresh(), $driver->party, self::DAY, self::DAY)['closing']);
        $this->get(route('panel.driver_ledger.show', $driver))->assertOk()->assertSee(__('driver_ledger.apart.title'))->assertSee('৳৩৪৫');

        $this->signInStaff($business, 'viewer');
        $page = $this->get(route('panel.driver_ledger.show', $driver))->assertOk();
        Access::allows('core.ledger.staff.view') ? $page->assertSee('৳৩৪৫') : $page->assertDontSee('৳৩৪৫');
        $role = DB::table('memberships')->where('business_id', $business->id)->where('user_id', auth()->id())->value('role_id');
        DB::table('role_permissions')->where('role_id', $role)->whereIn('permission', ['core.ledger.staff.view', 'hr.salary.view'])->delete();
        $this->freshAccess();
        $this->get(route('panel.driver_ledger.show', $driver))->assertOk()->assertDontSee('৳৩৪৫');
        DB::table('role_permissions')->where('role_id', $role)->where('permission', 'transport.collection.deposit.view')->delete();
        $this->freshAccess();
        $this->get(route('panel.driver_ledger.index'))->assertForbidden();
        $this->get(route('panel.driver_ledger.show', $driver))->assertForbidden();
    }

    public function test_today_on_his_page(): void
    {
        [, $business, $driver] = $this->ready(700, self::MOBILE);
        $view = $this->opened($business, $driver, $this->account());
        $this->openDay($business);
        $this->assertSame([70000, 0, 70000], array_values(array_intersect_key(OwnBook::of($view)['today'], ['due' => 1, 'in' => 1, 'left' => 1])));
        $this->pay($this->row($business), '500');
        $own = OwnBook::of($view);
        $this->assertSame([50000, 20000, 20000], [$own['today']['in'], $own['today']['left'], $own['balance']]);
        $this->assertSame([['shift' => 'full']], array_map(fn ($d) => ['shift' => $d['shift']], $own['duties']));

        // Paid ahead in the days before covers today.
        $this->clockAt('2026-12-22 09:00');
        $this->oldMoney($business, $driver, 5000, '2026-12-22');
        $this->clockAt(self::DAY.' 10:00');
        $this->assertSame(0, OwnBook::of($view)['today']['left']);
        $this->assertSame(2, DailyDeposit::query()->withoutGlobalScope('business')->count());
    }

    public function test_many_drivers_take_no_more_queries_than_few_and_the_copy_has_the_notes(): void
    {
        $this->clockAt(self::DAY.' 09:00');
        [, $business] = $this->owner();
        $n = 0;
        $add = function (int $count) use ($business, &$n) {
            for ($i = 0; $i < $count; $i++, $n++) {
                $driver = $this->driver($business, 'চালক '.$n, '+88017120001'.str_pad((string) $n, 2, '0', STR_PAD_LEFT));
                $this->target($business, $this->duty($business, $this->vehicle($business, 'ঢাকা থ ১১-'.(1000 + $n)), $driver), 700);
                $this->pay($this->row($business, self::DAY, $driver), '300');
                DriverViews::open($driver, (string) $business->owner_id);
            }
        };
        $count = function () {
            $this->get(route('panel.driver_ledger.index'))->assertOk();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(route('panel.driver_ledger.index'))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $add(2);
        $few = $count();
        $add(6);
        $this->assertEqualsWithDelta($few, $count(), 1);

        $sets = collect(ExportSets::business($business)['sets'])->keyBy('key');
        $this->assertCount(8, $sets['driver_views']['query']->get());
        $this->assertCount(0, $sets['driver_notes']['query']->get());
        $this->assertNotContains('user_id', $sets['driver_notes']['columns']);
    }
}
